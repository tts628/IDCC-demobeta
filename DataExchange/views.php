<?php
declare(strict_types=1);
namespace DataExchange;

final class ViewBuilder
{
    public function __construct(private array $contracts) {}
    private static function literal(string $value): string { return "'".str_replace("'","''",$value)."'"; }
    private static function convert(string $sql,string $type): string
    {
        if(!preg_match('/^(text|numeric(?:\(\d+,\d+\))?|timestamp(?:\(\d+\))?(?: without time zone)?|timestamptz(?:\(\d+\))?|timestamp(?:\(\d+\))? with time zone|time(?:\(\d+\))?(?: without time zone)?|date|bigint|integer|smallint|boolean|double precision|real|uuid|bytea)$/',$type))throw new SyncError('View 欄位型別不支援：'.$type);
        $text='('.$sql.')::text';
        if($type==='text')return $text;
        return 'CASE WHEN pg_input_is_valid('.$text.','.self::literal($type).') THEN ('.$text.')::'.$type.' ELSE NULL::'.$type.' END';
    }
    public function compile(array $sources,array $shapes=[],array $viewNames=[]): array
    {
        $result=[];
        foreach($this->contracts['views'] as $view){
            $name=$view['name'];$missing=[];$branches=[];
            if(isset($view['dynamic_table'])){
                $table=$view['dynamic_table'];$fields=$shapes[$name]??[];$seen=[];
                foreach($fields as$f)$seen[strtolower($f['name'])]=true;
                foreach($sources[$table]['columns']as$f)if(!isset($seen[strtolower($f['name'])])){$fields[]=['name'=>$f['source_name']??$f['name'],'pg_type'=>$f['pg_type']];$seen[strtolower($f['name'])]=true;}
                $view['aliases']=['S'=>$table];$view['from_sql']='{{table:'.$table.'}} S';$view['fields']=[];
                foreach($fields as$f)$view['fields'][]=['name'=>$f['name'],'type'=>$f['pg_type'],'expression'=>'{{S.'.$f['name'].':'.$f['pg_type'].'}}'];
            }
            foreach($view['union_tables']??[null] as$unionTable){
                $aliases=$view['aliases'];if($unionTable!==null)$aliases['S']=$unionTable;
                $expand=function(string $template,array &$absent)use($sources,$aliases):string{
                    return preg_replace_callback('/\{\{([^{}]+)\}\}/',function($m)use($sources,$aliases,&$absent){
                        $token=$m[1];
                        if(str_starts_with($token,'table:')){$table=substr($token,6);if(!isset($sources[$table]))throw new SyncError('View 未知來源表');return Schema::quote($sources[$table]['schema']).'.'.Schema::quote($sources[$table]['table']);}
                        if(!preg_match('/^([A-Za-z0-9]+)\.([^:]+):(.+)$/',$token,$parts)||!isset($aliases[$parts[1]]))throw new SyncError('View 定義格式不正確');
                        [, $alias,$field,$type]=$parts;$table=$aliases[$alias];$found=null;
                        foreach($sources[$table]['columns']as$c)if(strcasecmp($c['source_name']??$c['name'],$field)===0){$found=$c;break;}
                        if(!$found){$absent[$table.'.'.$field]=true;return 'NULL::'.$type;}
                        $sql=$alias.'.'.Schema::quote($found['name']);
                        if($type==='numeric'&&($found['pg_type']??'')==='boolean')return 'CASE WHEN '.$sql.' IS NULL THEN NULL::numeric WHEN '.$sql.' THEN 1::numeric ELSE 0::numeric END';
                        return self::convert($sql,$type);
                    },$template);
                };
                $fields=[];
                foreach($view['fields']as$f){
                    $absent=[];$sql=$expand($f['expression'],$absent);
                    if($absent){$sql='NULL::'.$f['type'];$missing+=$absent;}
                    $fields[]='('.$sql.')::'.$f['type'].' AS '.Schema::quote($f['name']);
                }
                $from=$view['from_sql'];if($unionTable!==null)$from='{{table:'.$unionTable.'}} S';
                $absent=[];$from=$expand($from,$absent);$missing+=$absent;
                $branches[]='SELECT '.implode(",\n",$fields).' FROM '.$from;
            }
            $actual=$viewNames[$name]??$name;
            $result[$name]=['name'=>$actual,'sql'=>'CREATE OR REPLACE VIEW "public".'.Schema::quote($actual).' AS '.implode("\nUNION ALL\n",$branches),'missing'=>array_keys($missing)];
        }
        return $result;
    }
}

final class ViewManager
{
    private array $contracts;
    public function __construct(private \PDO $pdo,private $emit)
    {
        $this->contracts=json_decode(file_get_contents(__DIR__.'/views.json'),true,512,JSON_THROW_ON_ERROR);
        $expected=['DispenserEvent','DispenserProduction','DyeEnergyUsage','DyeEvent','DyelotsBulkedRecipe','DyeMachines','DyeProduction','DyeStepVisits'];
        $names=array_column($this->contracts['views']??[],'name');sort($names);sort($expected);
        if($names!==$expected)throw new SyncError('必須包含指定八個 View，每個一次。');
    }
    private function relation(string $schema,string $name): ?array
    {
        $s=$this->pdo->prepare('SELECT c.relname,c.relkind FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? AND lower(c.relname)=lower(?)');$s->execute([$schema,$name]);$rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if(count($rows)>1)throw new SyncError('目標名稱大小寫不明確：'.$schema.'.'.$name);
        return $rows[0]??null;
    }
    public function plan(array $jobs,bool $report=true): array
    {
        $sources=[];$moves=[];$shapes=[];$viewNames=[];
        foreach($jobs as$job){
            $name=$job['table'];$raw=$this->relation('spc',$name);$legacy=$this->relation('public',$name);
            $schema='spc';
            if($raw&&$legacy&&$legacy['relkind']==='r')throw new SyncError('spc 與 public 同時存在原始表，請先確認保留哪一份：'.$name);
            if(!$raw&&$legacy){if($legacy['relkind']!=='r')throw new SyncError('原始表不在 spc，且 public 同名物件不是可搬移的表：'.$name);$schema='public';$moves[$name]=$legacy['relname'];}
            $target=(new PostgresTarget($this->pdo,$schema,true))->inspect($name,$job['columns']);
            $columns=[];foreach($job['columns']as$i=>$c){$c['source_name']=$c['name'];$c['name']=$target['columns'][$i];$columns[]=$c;}
            $sources[$name]=['schema'=>'spc','table'=>$target['table'],'columns'=>$columns];
        }
        foreach($this->contracts['views']as$view){
            $name=$view['name'];$relation=$this->relation('public',$name);
            if(!$relation)continue;
            if(isset($moves[$name])&&$relation['relkind']==='r')continue;
            if($relation['relkind']!=='v')throw new SyncError('public.'.$name.' 已被非 View 物件占用，請先保留資料改名；不會自動刪除。');
            $viewNames[$name]=$relation['relname'];
            if(isset($view['dynamic_table'])){
                $s=$this->pdo->prepare('SELECT a.attname AS name,pg_catalog.format_type(a.atttypid,a.atttypmod) AS pg_type FROM pg_catalog.pg_attribute a JOIN pg_catalog.pg_class c ON c.oid=a.attrelid JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? AND c.relname=? AND a.attnum>0 AND NOT a.attisdropped ORDER BY a.attnum');$s->execute(['public',$relation['relname']]);$shapes[$name]=$s->fetchAll(\PDO::FETCH_ASSOC);
            }
        }
        $compiled=(new ViewBuilder($this->contracts))->compile($sources,$shapes,$viewNames);
        if($report){
            foreach($moves as$name=>$actual)($this->emit)('原始表將保留資料搬移：public.'.$actual.' → spc.'.$actual);
            foreach($compiled as$name=>$view){($this->emit)('View '.$name.'：'.($view['missing']?'缺少欄位暫以 NULL 代替：'.implode(', ',$view['missing']):'來源欄位齊全'));}
        }
        return ['moves'=>$moves,'views'=>$compiled];
    }
    public function prepare(array $jobs): void
    {
        $plan=$this->plan($jobs,false);
        $this->pdo->exec('CREATE SCHEMA IF NOT EXISTS "spc"');
        foreach($plan['moves']as$actual)$this->pdo->exec('ALTER TABLE "public".'.Schema::quote($actual).' SET SCHEMA "spc"');
    }
    public function apply(array $jobs): void
    {
        $plan=$this->plan($jobs,false);
        foreach($plan['views']as$name=>$view){$this->pdo->exec($view['sql']);($this->emit)('View 已建立／更新：public.'.$view['name']);}
    }
}
