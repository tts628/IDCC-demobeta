<?php
declare(strict_types=1);
require_once realpath($_SERVER['DOCUMENT_ROOT'].'/common/autoload.php');
header('Content-Type: application/json; charset=utf-8');
use Config\DbMapper;
use function Config\SqlBridge\{query,fetch_array,free_stmt,close};
try{
    $conn=(new DbMapper())->getLink(['IDCC','ReturnDatesAsStrings']);
    $stmt=query($conn,'SELECT [Name],[Dyelot],[Color],[Step],[ActiveAlarms] FROM [DyeMachines] ORDER BY [Name]');
    if($stmt===false)throw new RuntimeException('Machine status query failed');
    $result=['ok'=>true,'Name'=>[],'Dyelot'=>[],'Color'=>[],'Step'=>[],'ActiveAlarms'=>[],'textcolor'=>[],'status'=>[],'machine_num'=>0];
    while($row=fetch_array($stmt,SQLSRV_FETCH_ASSOC)){
        $name=(string)($row['Name']??'');$dyelot=(string)($row['Dyelot']??'');$step=(string)($row['Step']??'');$alarms=$row['ActiveAlarms'];
        $raw=$row['Color'];$color='#ffffff';
        if(is_string($raw)&&preg_match('/^#[0-9a-f]{6}$/i',$raw))$color=$raw;
        elseif($raw!==null&&$raw!==''&&is_numeric($raw)){$value=(int)$raw;$color=sprintf('#%02x%02x%02x',$value&255,($value>>8)&255,($value>>16)&255);}
        $r=hexdec(substr($color,1,2));$g=hexdec(substr($color,3,2));$b=hexdec(substr($color,5,2));
        $result['Name'][]=[$name];$result['Dyelot'][]=[$dyelot];$result['Step'][]=[$step];$result['ActiveAlarms'][]=[(string)($alarms??'')];$result['Color'][]=$color;
        $result['textcolor'][]=$r*.299+$g*.587+$b*.114>=192?'#000000':'#ffffff';
        $result['status'][]=$alarms===null?'unknown':($dyelot===''&&$step===''?'idle':((string)$alarms!==''?'alarm':'running'));
    }
    $result['machine_num']=count($result['Name']);free_stmt($stmt);close($conn);
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(Throwable$error){
    http_response_code(503);
    echo json_encode(['ok'=>false,'code'=>'MACHINE_STATUS_UNAVAILABLE','message'=>'無法讀取機台資料，請確認連線、環境安裝與同步狀態。'],JSON_UNESCAPED_UNICODE);
}
