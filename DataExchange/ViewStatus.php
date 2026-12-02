<?php
declare(strict_types=1);
namespace DataExchange;

/** Read-only inspection of the synchronized PostgreSQL snapshot, never queries SPC. */
final class ViewStatus
{
    public function __construct(private \PDO $pdo) {}
    public function inspect(): array
    {
        $contracts=json_decode(file_get_contents(__DIR__.'/views.json'),true,512,JSON_THROW_ON_ERROR);
        $manifest=json_decode(file_get_contents(__DIR__.'/tables.json'),true,512,JSON_THROW_ON_ERROR);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $this->pdo->exec("SET LOCAL lock_timeout='3s'");
            $this->pdo->exec("SET LOCAL statement_timeout='10s'");
            $catalog=[];
            $sql="SELECT n.nspname,c.relname,c.relkind,a.attname,pg_catalog.format_type(a.atttypid,a.atttypmod) AS pg_type FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace LEFT JOIN pg_catalog.pg_attribute a ON a.attrelid=c.oid AND a.attnum>0 AND NOT a.attisdropped WHERE n.nspname IN ('public','spc') ORDER BY c.oid,a.attnum";
            foreach($this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC) as$r){
                $key=$r['nspname'].'.'.strtolower($r['relname']);
                if(isset($catalog[$key])&&$catalog[$key]['table']!==$r['relname'])throw new SyncError('目標名稱大小寫不明確，請先確認資料庫物件。');
                $catalog[$key]??=['schema'=>$r['nspname'],'table'=>$r['relname'],'kind'=>$r['relkind'],'columns'=>[]];
                if($r['attname']!==null)$catalog[$key]['columns'][]=['name'=>$r['attname'],'pg_type'=>$r['pg_type']];
            }
            $sources=[];$absent=[];$shapes=[];$names=[];
            foreach($manifest['tables']as$t){
                $name=$t['table'];$r=$catalog['spc.'.strtolower($name)]??null;
                if(!$r||!in_array($r['kind'],['r','p'],true))$absent[]=$name;
                $sources[$name]=$r??['schema'=>'spc','table'=>$name,'columns'=>[]];
            }
            foreach($contracts['views']as$v){
                $r=$catalog['public.'.strtolower($v['name'])]??null;
                if($r){$names[$v['name']]=$r['table'];if(isset($v['dynamic_table']))$shapes[$v['name']]=$r['columns'];}
            }
            $compiled=(new ViewBuilder($contracts))->compile($sources,$shapes,$names);$rows=[];
            foreach($contracts['views']as$v){
                $name=$v['name'];$r=$catalog['public.'.strtolower($name)]??null;
                $expected=isset($v['dynamic_table'])?array_column($sources[$v['dynamic_table']]['columns'],'name'):array_column($v['fields'],'name');
                $actual=array_column($r['columns']??[],'name');$lower=array_map('strtolower',$actual);
                $missingOutput=array_values(array_filter($expected,fn($c)=>!in_array(strtolower($c),$lower,true)));
                $dependencies=array_values(array_unique(array_merge(array_values($v['aliases']??[]),$v['union_tables']??[],isset($v['dynamic_table'])?[$v['dynamic_table']]:[])));
                $missingTables=array_values(array_intersect($dependencies,$absent));
                $status=!$r?'missing':($r['kind']!=='v'?'wrong_type':'ready');
                if($status==='ready'){
                    $this->pdo->exec('SAVEPOINT view_check');
                    try{$this->pdo->query('SELECT * FROM "public".'.Schema::quote($r['table']).' LIMIT 0');}
                    catch(\Throwable $e){$this->pdo->exec('ROLLBACK TO SAVEPOINT view_check');$status='unreadable';}
                    $this->pdo->exec('RELEASE SAVEPOINT view_check');
                }
                $missing=$compiled[$name]['missing'];
                if($status==='ready'&&($missing||$missingOutput||$missingTables))$status='partial';
                $rows[]=['name'=>$name,'status'=>$status,'column_count'=>count($actual),'columns'=>$actual,'missing_source_tables'=>$missingTables,'missing_source_columns'=>$missing,'missing_view_columns'=>$missingOutput];
            }
            $this->pdo->commit();
            return ['stage'=>'view_status','ok'=>true,'checked_at'=>gmdate('c'),'scope'=>'IDCC_SERVER PostgreSQL / synchronized spc snapshot','views'=>$rows];
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
