<?php
const MODULE_SETTINGS_FILE = 'models/parseModuleSettings.php';
const ENV_SETTINGS_FILE    = 'env/env.json';
const DB_FILE              = 'env/database_SPC.php';
$pathSegments = explode("/", parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH));
define('CLIENT_ROOT', $pathSegments[1]);
define('ROOT_PATH', $_SERVER['DOCUMENT_ROOT']);
class ProductionWeekStatisticsModel
{
    public function getDataByDateRange($dateRange)
    {

        try {
            $params = $dateRange;


            require_once realpath(ROOT_PATH . '/' . CLIENT_ROOT . '/' . DB_FILE);
            $productionStatisticsSql = "SELECT
                Week,
                Cast(Sum(TotalWeight) As Numeric(10, 2)) As 總產量
            FROM
                (
                    SELECT
                        SUBSTRING(CAST(DATENAME(Week, EndTime) as Varchar), 1, 3) + ' ' + SUBSTRING(CAST(DATENAME(YEAR, EndTime) As Varchar), 3, 2) As Week,
                        EndTime,
                        TotalWeight
                    FROM
                        Dyelots
                    WHERE
                        State = 3
                        And EndTime BETWEEN ?
                        And ?
                ) Sub
            GROUP BY
                Week
            ORDER BY
                Min(EndTime)";

            $productionStatisticsStmt = \Config\SqlBridge\prepare($conn, $productionStatisticsSql, $params);

            // Execute the statement
            if (!\Config\SqlBridge\execute($productionStatisticsStmt)) {
                // Handle invalid sql execution
                \Config\SqlBridge\close($conn);
                \Config\PageRuntime\debug(\Config\SqlBridge\errors());
                throw new Exception('SQL SRV ERROR');
            }

            $data[] = ["Week" => "Week", "總產量" => "總產量"];
            // Fetch results
            while ($row = \Config\SqlBridge\fetch_array($productionStatisticsStmt, SQLSRV_FETCH_ASSOC)) {
                $data[] = $row;
            }

            return json_encode($data);
        } catch (Exception $e) {
            // Handle errors appropriately
            echo 'Error: ' . $e->getMessage();
        }
    }
}