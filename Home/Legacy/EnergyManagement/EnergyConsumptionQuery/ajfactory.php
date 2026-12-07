<?php
// Error display follows the server configuration; diagnostics remain in the PHP log.
error_reporting(E_ALL);

require_once realpath($_SERVER['DOCUMENT_ROOT'] . "/common/autoload.php");
use Config\DbMapper;

$dbMapper = new DbMapper();
$link = $dbMapper->getLink(['IDCC']);

$factory_name = $_POST['factory_name'];
$machine_name_text = $_POST['machine_name_text'];
// echo $factory_name;
$sql = "select Name from $factory_name";
$result = \Config\SqlBridge\query($link, $sql) or \Config\PageRuntime\database_abort();
// $res = '';
$res = '<option value="Allmachine">' . $machine_name_text . '</option>';//翻譯
while ($row = \Config\SqlBridge\fetch_array($result)) {
    $res .= "<option value='{$row['Name']}'>{$row['Name']}</option>";//將對應的型號項目遞迴列出
}
;
echo $res
    ?>