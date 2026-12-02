<?php
declare(strict_types=1);

use HotelHub\Core\Database;
use HotelHub\Core\SqlScript;

require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/config/config.php';
$pdo = Database::connect($config['database']);
$files = glob(__DIR__ . '/migrations/0[1-9][5-9]_*.sql') ?: [];
sort($files, SORT_STRING);
if ($files === []) {
    fwrite(STDOUT, "Nuk ka migrime shtesë për aplikim.\n");
    exit(0);
}
foreach ($files as $file) {
    SqlScript::runFile($pdo, $file);
    fwrite(STDOUT, 'U aplikua ' . basename($file) . "\n");
}
fwrite(STDOUT, "Përditësimi përfundoi. Të dhënat ekzistuese nuk u fshinë.\n");
