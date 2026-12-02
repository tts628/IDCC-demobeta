<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','0');ini_set('log_errors','0');
require_once __DIR__.'/lib.php';require_once __DIR__.'/views.php';require_once __DIR__.'/ViewStatus.php';
try{
    $primary=strtolower(getenv('IDCC_DB_DRIVER')?:'')==='pgsql';
    $host=($primary?getenv('IDCC_DB_HOST'):false)?:getenv('IDCC_PG_HOST')?:'postgres';
    $port=($primary?getenv('IDCC_DB_PORT'):false)?:getenv('IDCC_PG_PORT')?:'5432';
    $name=($primary?getenv('IDCC_DB_NAME'):false)?:getenv('POSTGRES_DB')?:'BatchDyeingCentral';
    $user=($primary?getenv('IDCC_DB_UID'):false)?:getenv('POSTGRES_USER')?:'idcc';
    $password=($primary?getenv('IDCC_DB_PWD'):false)?:getenv('POSTGRES_PASSWORD');
    if(!$password)throw new RuntimeException('Configuration missing');
    foreach([$host,$port,$name]as$part)if(preg_match('/[;\x00-\x20]/',$part))throw new RuntimeException('Configuration invalid');
    $pdo=new PDO("pgsql:host=$host;port=$port;dbname=$name;connect_timeout=8",$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    echo json_encode((new DataExchange\ViewStatus($pdo))->inspect(),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
}catch(Throwable $e){
    echo json_encode(['stage'=>'view_status','ok'=>false,'message'=>'無法完成 View 檢查。請確認正式 PostgreSQL 已啟動、設定已套用且帳號具有讀取權限；若正在同步，請稍後重試。'],JSON_UNESCAPED_UNICODE).PHP_EOL;exit(1);
}
