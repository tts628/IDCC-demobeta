<?php
function Writecsv($filename, $data){
    //Write to local csv
    $f = fopen($filename,'w');
    if($f === false){
        die('Error writing the file ' . $filename);
    }
    foreach ($data as $row) {
        fputcsv($f, $row);
    }
    fclose($f);
}
function Readcsv($filename){
    $fallback = preg_match('/flag|MaxTimeLog/i', $filename) ? [[0, 0]] : [];
    if(!is_file($filename))return $fallback;
    $f = fopen($filename, 'r');
    if($f===false)throw new RuntimeException('CACHE_READ_FAILED');
    $readData=[];
    try { while(($row=fgetcsv($f))!==false)$readData[]=$row; }
    finally { fclose($f); }
    return $readData ?: $fallback;
}
$flag = Readcsv("./DyelotOverview_check_update.csv");
if(isset($_REQUEST["reset"])){
    $flag[0][0] = 0;
    Writecsv("./DyelotOverview_check_update.csv",$flag);
}
echo ($flag[0])[0];
?>