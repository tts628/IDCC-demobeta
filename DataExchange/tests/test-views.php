<?php
require __DIR__.'/../lib.php';require __DIR__.'/../views.php';
use DataExchange\{Schema,ViewBuilder,ViewManager,SyncError};
function verify($ok,$message){if(!$ok)throw new Exception($message);}
final class ViewCatalog extends PDO {
    public array $relations=[],$fields=[],$sql=[];
    public function __construct(array $jobs){foreach($jobs as$j){$t=$j['table'];$this->relations['public'][$t]='r';$this->fields['public'][$t]=$j['columns'];}}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new ViewStatement($this,$query);}
    public function exec(string $sql):int|false{
        $this->sql[]=$sql;
        if(preg_match('/^ALTER TABLE "public"\."([^"]+)" SET SCHEMA "spc"$/',$sql,$m)){
            $t=$m[1];$this->relations['spc'][$t]=$this->relations['public'][$t];$this->fields['spc'][$t]=$this->fields['public'][$t];unset($this->relations['public'][$t],$this->fields['public'][$t]);
        }
        if(preg_match('/^CREATE OR REPLACE VIEW "public"\."([^"]+)"/',$sql,$m))$this->relations['public'][$m[1]]='v';
        return 0;
    }
}
final class ViewStatement extends PDOStatement {
    private array $params=[];
    public function __construct(private ViewCatalog $db,private string $query){}
    public function execute(?array $params=null):bool{$this->params=$params??[];return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        [$schema,$table]=$this->params+['',''];
        if(str_contains($this->query,'pg_catalog.pg_class')&&!str_contains($this->query,'pg_catalog.pg_attribute')){
            $rows=[];foreach($this->db->relations[$schema]??[]as$n=>$kind)if(strcasecmp($n,$table)===0)$rows[]=['oid'=>'42','relname'=>$n,'relkind'=>$kind,'relrowsecurity'=>false];return $rows;
        }
        if(str_contains($this->query,'information_schema.columns'))return array_map(fn($c)=>['column_name'=>$c['name'],'is_generated'=>'NEVER','is_identity'=>'NO','column_default'=>null],$this->db->fields[$schema][$table]??[]);
        if(str_contains($this->query,'pg_catalog.pg_attribute'))return [['name'=>'ID','pg_type'=>'text']];
        return [];
    }
    public function fetchColumn(int $column=0):mixed{return 0;}
}
$names=['DispenserEvent','DyelotsBulkedRecipe','Dyelots','StepVisits','Delays','Alarms','Machines'];
$columns=Schema::columns([['Name'=>'ID','Type'=>-9]]);$jobs=array_map(fn($t)=>['table'=>$t,'columns'=>$columns],$names);
$db=new ViewCatalog($jobs);$manager=new ViewManager($db,static fn($m)=>null);$plan=$manager->plan($jobs);
verify(count($plan['moves'])===7&&count($plan['views'])===8&&!$db->sql,'Check must plan without writes');
verify(str_contains($plan['views']['DyeEnergyUsage']['sql'],'NULL::numeric'),'Missing energy column must be a typed NULL');
$manager->prepare($jobs);$manager->apply($jobs);
verify(count($db->relations['spc'])===7&&count($db->relations['public'])===8,'Migration did not separate seven tables and eight views');
verify(!preg_match('/DROP|CASCADE|TRUNCATE/',implode("\n",$db->sql)),'Migration deleted objects');
$again=$manager->plan($jobs);verify(!$again['moves'],'Migration not repeatable');$manager->apply($jobs);
$db->relations['public']['DyeProduction']='r';
try{$manager->plan($jobs);throw new Exception('Occupied table name accepted');}catch(SyncError$error){}
$contracts=json_decode(file_get_contents(__DIR__.'/../views.json'),true);$sources=[];
foreach($jobs as$j)$sources[$j['table']]=['schema'=>'spc','table'=>$j['table'],'columns'=>$j['columns']];
$builder=new ViewBuilder($contracts);$before=$builder->compile($sources);
$sources['StepVisits']['columns']=array_merge($columns,Schema::columns([['Name'=>'waterused','Type'=>3,'Precision'=>18,'Scale'=>2],['Name'=>'Dyelot','Type'=>-9],['Name'=>'EndTime','Type'=>93,'Scale'=>3]]));
$after=$builder->compile($sources,['DyeStepVisits'=>[['name'=>'ID','pg_type'=>'text']]]);
verify(str_contains($after['DyeEnergyUsage']['sql'],'S."waterused"')&&!in_array('StepVisits.WaterUsed',$after['DyeEnergyUsage']['missing']),'New case-insensitive source field not linked');
verify(strpos($after['DyeStepVisits']['sql'],'AS "ID"')<strpos($after['DyeStepVisits']['sql'],'AS "waterused"'),'Dynamic columns reordered existing view');
echo "PASS: view NULL fallback, future fields, case mapping, read-only planning, scoped migration, repeats and name collision protection\n";
