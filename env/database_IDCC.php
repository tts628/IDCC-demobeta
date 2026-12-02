<?php
// Choose Demo SQL Server or primary PostgreSQL using the saved Demo flag.
require_once __DIR__ . '/idcc-mode.php';
if (idccDemoMode()) {
    require __DIR__ . '/database_IDCC_DEMO.php';
} else {
    require __DIR__ . '/database_IDCC_POSTGRES.php';
}
