<?php
// Error display follows the server configuration; diagnostics remain in the PHP log.
error_reporting(E_ALL);

require_once realpath($_SERVER['DOCUMENT_ROOT'] . "/common/autoload.php");
use Config\DbMapper;

$dbMapper = new DbMapper();
$link = $dbMapper->getLink(['IDCC']);

$factory_name=$_POST['factory_name'];
$machine_name_text=$_POST['machine_name_text'];

if(stripos($factory_name, " OR ") !== false || 
stripos($factory_name, " ") !== false || 
stripos($factory_name, "%") !== false || 
stripos($factory_name, "'") !== false || 
stripos($factory_name, "{") !== false || 
stripos($factory_name, "}") !== false || 
stripos($factory_name, "[") !== false || 
stripos($factory_name, "]") !== false || 
stripos($factory_name, "(") !== false || 
stripos($factory_name, ")") !== false || 
stripos($factory_name, "<") !== false || 
stripos($factory_name, ">") !== false || 
stripos($factory_name, "#") !== false || 
stripos($factory_name, "!") !== false || 
stripos($factory_name, "|") !== false || 
stripos($factory_name, "&") !== false || 
stripos($factory_name, ";") !== false || 
stripos($factory_name, ":") !== false || 
stripos($factory_name, "$") !== false || 
stripos($factory_name, "*") !== false || 
stripos($factory_name, "=") !== false || 
stripos($factory_name, ",") !== false || 
stripos($factory_name, ".") !== false || 
strlen($factory_name) > 15){
    echo "detected sensitive cases<br>";
    $factory_name = null;
}
if(stripos($machine_name_text, " OR ") !== false || 
stripos($machine_name_text, " ") !== false || 
stripos($machine_name_text, "%") !== false || 
stripos($machine_name_text, "'") !== false || 
stripos($machine_name_text, "{") !== false || 
stripos($machine_name_text, "}") !== false || 
stripos($machine_name_text, "[") !== false || 
stripos($machine_name_text, "]") !== false || 
stripos($machine_name_text, "(") !== false || 
stripos($machine_name_text, ")") !== false || 
stripos($machine_name_text, "<") !== false || 
stripos($machine_name_text, ">") !== false || 
stripos($machine_name_text, "#") !== false || 
stripos($machine_name_text, "!") !== false || 
stripos($machine_name_text, "|") !== false || 
stripos($machine_name_text, "&") !== false || 
stripos($machine_name_text, ";") !== false || 
stripos($machine_name_text, ":") !== false || 
stripos($machine_name_text, "$") !== false || 
stripos($machine_name_text, "*") !== false || 
stripos($machine_name_text, "=") !== false || 
stripos($machine_name_text, ",") !== false || 
stripos($machine_name_text, ".") !== false || 
strlen($machine_name_text) > 15){
    echo "detected sensitive cases<br>";
    $machine_name_text = null;
}

// echo $factory_name;
$sql="select Name from $factory_name";
$result=\Config\SqlBridge\query($link,$sql)or \Config\PageRuntime\database_abort();
// $res = '';
$res = '<option value="Allmachine">'.$machine_name_text.'</option>';//翻譯
while($row=\Config\SqlBridge\fetch_array($result)){
    $res .= "<option value='{$row['Name']}'>{$row['Name']}</option>";//將對應的型號項目遞迴列出
};
echo $res
?>
