<?php
require __DIR__.'/../lib.php';require __DIR__.'/../views.php';
use DataExchange\{ViewBuilder,Schema};
$c=json_decode(file_get_contents(__DIR__.'/../views.json'),true);
$tables=['DispenserEvent','DyelotsBulkedRecipe','Dyelots','StepVisits','Delays','Alarms','Machines'];$minimal=[];$full=[];
foreach($tables as$t){$minimal[$t]=['schema'=>'spc','table'=>$t,'columns'=>Schema::columns([['Name'=>'ID','Type'=>-9]])];$full[$t]=$minimal[$t];}
foreach($c['views']as$v){if(isset($v['dynamic_table']))continue;
 foreach($v['fields']as$f){preg_match_all('/\{\{([A-Za-z0-9]+)\.([^:]+):([^}]+)\}\}/',$f['expression'],$matches,PREG_SET_ORDER);
 foreach($matches as$m){$ts=[$v['aliases'][$m[1]]];if(isset($v['union_tables'])&&$m[1]==='S')$ts=$v['union_tables'];foreach($ts as$t){$exists=false;foreach($full[$t]['columns']as$col)if(strcasecmp($col['name'],$m[2])===0)$exists=true;if(!$exists)$full[$t]['columns'][]=Schema::columns([['Name'=>$m[2],'Type'=>-9]])[0];}}
 }
}
foreach($full['Dyelots']['columns']as&$column)if(strcasecmp($column['name'],'ReDye')===0)$column['name']='ReDye';unset($column);
$builder=new ViewBuilder($c);$added=$minimal;
foreach(['WaterUsed','EndTime','Dyelot']as$n)$added['StepVisits']['columns'][]=Schema::columns([['Name'=>$n,'Type'=>-9]])[0];
$shapes=['DyeStepVisits'=>[['name'=>'ID','pg_type'=>'text']]];
echo json_encode(['minimal'=>['sources'=>$minimal,'views'=>$builder->compile($minimal)],'added'=>['sources'=>$added,'views'=>$builder->compile($added,$shapes)],'full'=>['sources'=>$full,'views'=>$builder->compile($full)]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
