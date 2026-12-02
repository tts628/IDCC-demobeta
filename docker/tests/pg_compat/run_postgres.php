<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__,3);
require $root.'/common/Config/PgConnection.php';require $root.'/common/Config/SqlBridge.php';require $root.'/common/Config/ApplicationSchema.php';
$dsn=getenv('IDCC_TEST_PG_DSN')?:'';
$memory=getenv('IDCC_TEST_ALLOW_MEMORY')==='1'&&str_contains($dsn,'host=127.0.0.1')&&str_contains($dsn,'port=15439');
if(!$memory&&!preg_match('/(?:^|;)dbname=idcc_compat_test[a-z0-9_]*(?:;|$)/',$dsn)){
    fwrite(STDERR,"Set IDCC_TEST_PG_DSN to a disposable idcc_compat_test database. Production database names are refused.\n");exit(2);
}
$user=getenv('IDCC_TEST_PG_USER')?:'idcc';$password=getenv('IDCC_TEST_PG_PASSWORD')?:'';
$raw=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(in_array('--initialize',$argv,true))(new Config\ApplicationSchema($raw,static fn($m)=>null))->apply();
$raw=null;
$db=new Config\PgConnection($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$cases=json_decode(file_get_contents(__DIR__.'/queries.json'),true,512,JSON_THROW_ON_ERROR);$failed=[];$passed=0;
foreach($cases as$i=>$q){
    try{
        $db->beginTransaction();$sql=$db->translate($q['sql']);$stmt=$db->prepare($q['sql']);
        $bind=preg_replace("~'(?:''|[^'])*'|--[^\r\n]*|/\*.*?\*/~s",' ',$sql);preg_match_all('/(?<!:):([A-Za-z_]\w*)/',$bind,$names);
        $params=$names[1]?array_fill_keys(array_unique($names[1]),null):array_fill(0,substr_count($bind,'?'),null);
        $stmt->execute($params);if($stmt->columnCount())$stmt->fetchAll(PDO::FETCH_ASSOC);$passed++;
    }catch(Throwable$error){$failed[]=['case'=>$i,'file'=>$q['file'],'state'=>$error instanceof PDOException?($error->errorInfo[0]??'PDO'):'TRANSLATION'];}
    finally{if($db->inTransaction())$db->rollBack();}
}
$dateCases=[['minute','2026-12-01 10:00:59','2026-12-01 10:01:00',1],['hour','2026-12-01 10:59:59','2026-12-01 11:00:00',1],['day','2026-12-01 23:59:59','2026-12-02 00:00:00',1],['month','2026-11-30','2026-12-01',1],['year','2025-12-31','2026-01-01',1],['week','2026-12-05','2026-12-06',1],['quarter','2026-03-31','2026-04-01',1]];
foreach($dateCases as[$unit,$a,$b,$expected])if((int)$db->query("SELECT DATEDIFF($unit,'$a','$b')")->fetchColumn()!==$expected)$failed[]=['case'=>'date_boundary_'.$unit];
if($db->query("SELECT 'prefix%s_suffix' AS Value")->fetchColumn()!=='prefix%s_suffix')$failed[]=['case'=>'literal_percent_preservation'];
echo json_encode(['queries_passed'=>$passed,'queries_total'=>count($cases),'failures'=>$failed],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;exit($failed?1:0);
