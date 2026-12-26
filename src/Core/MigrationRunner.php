<?php
declare(strict_types=1);

namespace HotelHub\Core;

use PDO;
use RuntimeException;
use Throwable;

final readonly class MigrationRunner
{
    public function __construct(private PDO $pdo)
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS hotelhub_migration_steps (
            version INT UNSIGNED NOT NULL, step_no INT UNSIGNED NOT NULL,
            checksum CHAR(64) NOT NULL, state ENUM('running','failed','done') NOT NULL,
            PRIMARY KEY (version, step_no)
        ) ENGINE=InnoDB");
    }

    /** Caller holds the database migration lock for the whole batch. */
    public function apply(int $version, string $sql): void
    {
        $steps = SqlScript::split($sql);
        $history = $this->pdo->prepare('SELECT * FROM hotelhub_migration_steps WHERE version=? ORDER BY step_no');
        $history->execute([$version]);
        $previous = $history->fetchAll(PDO::FETCH_ASSOC);
        if (!$steps || count($previous) > count($steps)) {
            throw new RuntimeException("Migrimi $version është bosh ose është shkurtuar.");
        }
        $save = $this->pdo->prepare("INSERT INTO hotelhub_migration_steps VALUES (?, ?, ?, 'running')
            ON DUPLICATE KEY UPDATE checksum=VALUES(checksum), state='running'");
        $mark = $this->pdo->prepare('UPDATE hotelhub_migration_steps SET state=? WHERE version=? AND step_no=?');
        foreach ($steps as $i => $statement) {
            $number = $i + 1;
            $hash = hash('sha256', $statement);
            $old = $previous[$i] ?? null;
            if ($old && $old['state'] === 'done') {
                if ($hash !== $old['checksum'] || (int) $old['step_no'] !== $number) {
                    throw new RuntimeException("Migrimi $version, hapi $number i aplikuar ka ndryshuar.");
                }
                continue;
            }
            if ($old && $old['state'] === 'running') {
                throw new RuntimeException("Migrimi $version, hapi $number u ndërpre. Verifikoni skemën para vendosjes së gjendjes done ose failed.");
            }

            // MySQL commits DDL implicitly. An interrupted DDL must be reconciled before retry.
            $transactional = preg_match('/^(INSERT|UPDATE|DELETE|REPLACE)\b/i', $statement) === 1;
            if ($transactional) $this->pdo->beginTransaction();
            try {
                $save->execute([$version, $number, $hash]);
                $this->pdo->exec($statement);
                if ($transactional) {
                    $mark->execute(['done', $version, $number]);
                    $this->pdo->commit();
                    continue;
                }
            } catch (Throwable $error) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                } elseif (!$transactional && $error instanceof \PDOException && !str_starts_with((string) $error->getCode(), '08')) {
                    $mark->execute(['failed', $version, $number]);
                }
                throw new RuntimeException("Migrimi $version, hapi $number dështoi: " . $error->getMessage(), 0, $error);
            }
            $mark->execute(['done', $version, $number]);
        }
        $this->pdo->prepare('INSERT INTO hotelhub_schema_migrations (version) VALUES (?)')->execute([$version]);
    }
}
