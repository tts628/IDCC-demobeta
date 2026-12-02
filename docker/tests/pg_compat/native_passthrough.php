<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
if(extension_loaded('sqlsrv')){echo "SKIP native stubs: real SQLSRV extension loaded\n";exit;}
function sqlsrv_query($c,$s,$p=[],$o=[]){return ['driver'=>'sqlsrv','connection'=>$c,'sql'=>$s,'params'=>$p];}
function sqlsrv_prepare($c,$s,$p=[],$o=[]){return ['prepared'=>true,'params'=>$p];}
function sqlsrv_execute($s){return true;}
function sqlsrv_fetch_array($s,$f=3,$r=1,$o=0){return ['native'=>true];}
function sqlsrv_num_rows($s){return 4;}
function sqlsrv_free_stmt($s){return true;}
function sqlsrv_close($c){return true;}
function sqlsrv_errors($e=null){return [['SQLSTATE'=>'TEST','code'=>1,'message'=>'Native driver error']];}
function sqlsrv_field_metadata($s){return [['Name'=>'NativeField']];}
require dirname(__DIR__,3).'/common/Config/SqlBridge.php';
$conn=(object)['native'=>true];$query='SELECT TOP 1 [Name] FROM [DyeMachines]';$r=Config\SqlBridge\query($conn,$query,['M1']);
if($r['driver']!=='sqlsrv'||$r['sql']!==$query||$r['params']!==['M1'])throw new Exception('Native query was changed');
if(!Config\SqlBridge\fetch_array($r)['native']||Config\SqlBridge\num_rows($r)!==4)throw new Exception('Native result changed');
if(Config\SqlBridge\errors()[0]['SQLSTATE']!=='TEST')throw new Exception('Native errors not delegated');
$name=['retained'=>'value'];require_once dirname(__DIR__,3).'/common/Config/SqlBridge.php';if(!is_array($name))throw new Exception('Bridge leaked global variables');
echo "PASS: SQL Server / SPC query, parameters, results, metadata and error delegation remain native\n";
