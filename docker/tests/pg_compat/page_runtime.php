<?php
require dirname(__DIR__,3).'/common/Config/SqlBridge.php';
use function Config\PageRuntime\{format_date,modify_date,debug};
foreach([null,'', 'not-a-date']as$value)if(format_date($value,'Y-m-d')!=='')throw new Exception('Invalid date not blank');
if(format_date('2026-12-07 05:58:56','m-d H:i')!=='12-07 05:58')throw new Exception('String date');
$date=new DateTime('2026-12-07 05:58:56');if(format_date($date,'m-d H:i')!=='12-07 05:58')throw new Exception('Native date');
if(format_date(modify_date('2026-12-07 05:58:56','+7 hours'),'H:i')!=='12:58')throw new Exception('String modify');
if(modify_date(null,'+7 hours')!==null)throw new Exception('Null modify');
ob_start();debug(['Customer'=>'PRIVATE','SQL'=>'PRIVATE']);$text=ob_get_clean();if($text!=='')throw new Exception('Dump output');
echo 'PASS null/string/DateTime formatting, date modification and suppressed data dumps'.PHP_EOL;
