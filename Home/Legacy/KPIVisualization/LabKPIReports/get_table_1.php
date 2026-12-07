<?php
$table_arr=[];
// Error display follows the server configuration; diagnostics remain in the PHP log.
error_reporting(E_ALL);

require_once realpath($_SERVER['DOCUMENT_ROOT'] . "/common/autoload.php");
use Config\DbMapper;

$dbMapper = new DbMapper();
$link = $dbMapper->getLink(['IDCC']);

$sql_machine = "SELECT distinct(
    case when [Machine]='1' then 'LA600-1'
         when [Machine]='2' then 'LA600-2'
         when [Machine]='3' then 'LA600-3'
         end ) as'Name' FROM LabProduction
         order by Name";
$result_machine = \Config\SqlBridge\query($link, $sql_machine) or \Config\PageRuntime\database_abort();
while ($row_machine = \Config\SqlBridge\fetch_array($result_machine)) {
    $machine = $row_machine['Name'];

    // $note = $row_machine['Note'];
    $note = '';
    if ($note == '') {
        $note = '';
    }

    $sql = "select TOP 1 * from LabEvent where case when [Machine]='LA600-160-1' then 'LA600-1'
    when [Machine]='LA600-160-' then 'LA600-2'
    when [Machine]='LA600-160-3' then 'LA600-3'
    end ='$machine' order by CreateDate desc";
    $result = \Config\SqlBridge\query($link, $sql, array(), array("Scrollable" => 'static'));

    $num = \Config\SqlBridge\num_rows($result);
    //    echo json_encode($num);

    //    echo $num;
    if ($num > 0) {
        while ($row = \Config\SqlBridge\fetch_array($result)) {
            $description = $row['Description'];
            $create_date = (\Config\PageRuntime\format_date($row['CreateDate'] ?? null, 'Y-m-d H:i:s'));
            $state = $row['IdccEventType'];

        }
    } else {
        $description = '無異狀';
        $create_date = '';
        $state = '';

    }

    $table_arr[] = array('name' => $machine, 'description' => $description, 'note' => $note, 'date' => $create_date, 'state' => $state);

}


//echo $table_arr;
echo json_encode($table_arr);
\Config\SqlBridge\close($link);

?>