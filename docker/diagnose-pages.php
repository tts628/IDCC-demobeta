<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/common/autoload.php';
require_once dirname(__DIR__).'/DataExchange/lib.php';
try{
    $pdo=(new Config\DbMapper())->getPdo(['IDCC_SERVER']);
    $manifest=json_decode(file_get_contents(__DIR__.'/application-schema.json'),true,512,JSON_THROW_ON_ERROR);
    $views=json_decode(file_get_contents(dirname(__DIR__).'/DataExchange/views.json'),true,512,JSON_THROW_ON_ERROR);
    $catalog=[];foreach($pdo->catalog()as$r)$catalog[$r['schema'].'.'.strtolower($r['name'])]=$r;
    $missing=[];foreach($manifest['tables']as$t)if(!isset($catalog['public.'.strtolower($t['name'])]))$missing[]=$t['name'];
    foreach($views['views']as$v){if(!isset($catalog['public.'.strtolower($v['name'])])){$missing[]=$v['name'];continue;}$pdo->query('SELECT * FROM public.'.DataExchange\Schema::quote($v['name']).' LIMIT 0');}
    echo json_encode(['stage'=>'postgres_pages','ok'=>!$missing,'application_tables'=>count($manifest['tables']),'business_views'=>count($views['views']),'missing_objects'=>$missing,'translator'=>true],JSON_UNESCAPED_UNICODE).PHP_EOL;
    exit($missing?1:0);
}catch(Throwable$error){echo json_encode(['stage'=>'postgres_pages','ok'=>false,'code'=>'SCHEMA_OR_TRANSLATOR_NOT_READY','message'=>'請先重建映像並重新執行安裝，確認資料表與 View 初始化完成。'],JSON_UNESCAPED_UNICODE).PHP_EOL;exit(1);}
