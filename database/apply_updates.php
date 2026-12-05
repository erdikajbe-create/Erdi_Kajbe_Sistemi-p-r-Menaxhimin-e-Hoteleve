<?php
declare(strict_types=1);

use HotelHub\Core\Database;
use HotelHub\Core\SqlScript;

require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/config/config.php';
$pdo = Database::connect($config['database']);
$files = glob(__DIR__ . '/migrations/[0-9][0-9][0-9]_*.sql') ?: [];
sort($files, SORT_STRING);
$historyExists = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'hotelhub_schema_migrations'",
)->fetchColumn() > 0;
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS hotelhub_schema_migrations ('
    . 'version INT UNSIGNED NOT NULL PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'
    . ') ENGINE=InnoDB',
);
$tableCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' AND table_name <> 'hotelhub_schema_migrations'",
)->fetchColumn();
if (!$historyExists && $tableCount > 0) {
    $legacyParkingSchema = (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'parking_incidents'",
    )->fetchColumn() > 0;
    if (!$legacyParkingSchema) {
        throw new RuntimeException(
            'Databaza ekzistuese nuk ka histori migrimesh dhe skema nuk mund të njihet si versioni 044. '
            . 'Për siguri, migrimet nuk u ekzekutuan; verifikoni versionin e databazës dhe regjistroni migrimet e aplikuara para vazhdimit.',
        );
    }
    $pdo->exec('INSERT INTO hotelhub_schema_migrations (version) VALUES (44)');
    fwrite(STDOUT, "U njoh skema ekzistuese deri te migrimi 044.\n");
}
if ($tableCount === 0) {
    throw new RuntimeException('Databaza është bosh. Krijojeni fillimisht me database/setup.php; apply_updates.php përdoret vetëm për përditësime.');
}
$lastApplied = (int) $pdo->query('SELECT COALESCE(MAX(version), 0) FROM hotelhub_schema_migrations')->fetchColumn();
if ($files === []) {
    fwrite(STDOUT, "Nuk ka migrime shtesë për aplikim.\n");
    exit(0);
}
foreach ($files as $file) {
    $version = (int) substr(basename($file), 0, 3);
    if ($version < 15) {
        continue;
    }
    if ($version <= $lastApplied) {
        continue;
    }
    SqlScript::runFile($pdo, $file);
    $statement = $pdo->prepare('INSERT INTO hotelhub_schema_migrations (version) VALUES (:version)');
    $statement->execute(['version' => $version]);
    $lastApplied = $version;
    fwrite(STDOUT, 'U aplikua ' . basename($file) . "\n");
}
SqlScript::runFile($pdo, __DIR__ . '/seed_vip_room.sql');
fwrite(STDOUT, "Përditësimi përfundoi. Të dhënat ekzistuese nuk u fshinë.\n");
