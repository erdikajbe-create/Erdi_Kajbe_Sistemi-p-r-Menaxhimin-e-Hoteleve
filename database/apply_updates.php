<?php
declare(strict_types=1);

use HotelHub\Core\Database;
use HotelHub\Core\MigrationRunner;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['app']['timezone']);
$pdo = Database::connect($config['database']);
$lock = 'hh:' . substr(hash('sha256', $config['database']['database']), 0, 48);
if ((int) $pdo->query("SELECT GET_LOCK('$lock', 0)")->fetchColumn() !== 1) {
    throw new RuntimeException('Një proces tjetër po aplikon migrimet.');
}
try {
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
    if ((!$historyExists || !$pdo->query('SELECT COUNT(*) FROM hotelhub_schema_migrations')->fetchColumn()) && $tableCount > 0) {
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
    $runner = new MigrationRunner($pdo);
    foreach ($files as $file) {
        $version = (int) substr(basename($file), 0, 3);
        if ($version < 15) {
            continue;
        }
        if ($version <= $lastApplied) {
            continue;
        }
        $runner->apply($version, (string) file_get_contents($file));
        fwrite(STDOUT, 'U aplikua ' . basename($file) . "\n");
    }
} finally {
    $pdo->query("SELECT RELEASE_LOCK('$lock')");
}
