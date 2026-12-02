<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/common/Config/ApplicationSchema.php';
try{
    $host=getenv('IDCC_DB_HOST')?:'postgres';$port=getenv('IDCC_DB_PORT')?:'5432';$database=getenv('IDCC_DB_NAME')?:getenv('POSTGRES_DB')?:'BatchDyeingCentral';
    foreach([$host,$port,$database]as$v)if(preg_match('/[;\x00-\x20]/',$v))throw new RuntimeException('Invalid database setting');
    $pdo=new PDO("pgsql:host=$host;port=$port;dbname=$database;connect_timeout=15",getenv('IDCC_DB_UID')?:'idcc',getenv('IDCC_DB_PWD')?:getenv('POSTGRES_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    (new Config\ApplicationSchema($pdo,static function($m){echo $m.PHP_EOL;}))->apply();
}catch(Throwable$error){fwrite(STDERR,'Application schema setup failed; no schema transaction was committed. Check PostgreSQL permissions and data exchange status.'.PHP_EOL);exit(1);}
