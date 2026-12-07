<?php
declare(strict_types=1);
namespace Config\PageRuntime;

function format_date($value,string $format):string
{
    if($value===null||$value==='')return '';
    if($value instanceof \DateTimeInterface)return $value->format($format);
    if(!is_string($value))return '';
    try{return (new \DateTimeImmutable($value))->format($format);}
    catch(\Exception $error){error_log('[IDCC] INVALID_DATE_VALUE');return '';}
}
function modify_date($value,string $modifier)
{
    if($value===null||$value==='')return null;
    try{
        if(!$value instanceof \DateTimeInterface)$value=new \DateTimeImmutable((string)$value);
        return $value->modify($modifier);
    }catch(\Exception $error){error_log('[IDCC] INVALID_DATE_VALUE');return null;}
}
/** Suppress legacy dumps; do not send database contents or driver messages to the browser. */
function debug(...$values):string
{
    foreach($values as$value)if(is_array($value))foreach($value as$item){
        if(is_array($item)&&isset($item['SQLSTATE'])){
            $state=preg_match('/^[A-Z0-9]{5}$/',(string)$item['SQLSTATE'])?$item['SQLSTATE']:'HY000';
            error_log('[IDCC] DATABASE_QUERY_FAILED SQLSTATE='.$state);
            return 'DATABASE_QUERY_FAILED';
        }
    }
    return '';
}
function database_abort():never
{
    debug(\Config\SqlBridge\errors());
    while(ob_get_level()>0){if(!ob_end_clean())break;}
    if(!headers_sent()){http_response_code(500);header('Content-Type: application/json; charset=utf-8');}
    echo json_encode(['ok'=>false,'code'=>'DATABASE_QUERY_FAILED','message'=>'資料查詢失敗，請檢查資料庫結構、權限與伺服器紀錄。'],JSON_UNESCAPED_UNICODE);
    exit;
}
