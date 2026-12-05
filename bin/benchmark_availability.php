<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use HotelHub\Core\SqlScript;
use HotelHub\Repositories\AvailabilityRepository;

require dirname(__DIR__) . '/vendor/autoload.php';
Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$database = (string) (getenv('BENCH_DB_DATABASE') ?: ($_ENV['BENCH_DB_DATABASE'] ?? ''));
$reset = in_array('--reset', $argv, true);
if (!preg_match('/^[a-zA-Z0-9_]+_benchmark$/', $database)) {
    fwrite(STDERR, "Vendos BENCH_DB_DATABASE me prapashtesën _benchmark (p.sh. hotelhub_benchmark).\n");
    exit(2);
}
if ($database === (string) ($_ENV['DB_DATABASE'] ?? 'hotelhub')) {
    fwrite(STDERR, "Databaza benchmark duhet të jetë e ndarë nga DB_DATABASE.\n");
    exit(2);
}

$host = $_ENV['DB_HOST'] ?? '127.0.0.1';
$port = $_ENV['DB_PORT'] ?? '3306';
$user = $_ENV['DB_USERNAME'] ?? 'root';
$password = $_ENV['DB_PASSWORD'] ?? '';
$pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$exists = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ' . $pdo->quote($database))->fetchColumn() > 0;
if ($exists && !$reset) {
    fwrite(STDERR, "Databaza benchmark ekziston. Përdor --reset vetëm nëse pranon fshirjen e saj.\n");
    exit(2);
}
if ($reset) {
    $pdo->exec("DROP DATABASE IF EXISTS `{$database}`");
}
$pdo->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$database}`");

try {
    foreach (SqlScript::files(dirname(__DIR__) . '/database', false) as $file) {
        SqlScript::runFile($pdo, $file);
    }

    $pdo->exec("INSERT INTO users (name, email, password_hash, role) VALUES ('Benchmark Guest', 'benchmark@example.test', 'disabled', 'guest')");
    $userId = (int) $pdo->lastInsertId();
    $guest = $pdo->prepare("INSERT INTO guests (user_id, first_name, last_name, email) VALUES (?, 'Benchmark', 'Guest', 'benchmark@example.test')");
    $guest->execute([$userId]);
    $guestId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO room_types (name, description, base_price, capacity) VALUES ('Benchmark', 'Synthetic load-test room type', 100.00, 2)");
    $roomType = (int) $pdo->lastInsertId();

    $roomInsert = $pdo->prepare("INSERT INTO rooms (room_type_id, number, floor, status) VALUES (:type, :number, :floor, 'available')");
    $roomIds = [];
    for ($i = 1; $i <= 200; $i++) {
        $roomInsert->execute(['type' => $roomType, 'number' => sprintf('B%07d', $i), 'floor' => 1 + intdiv($i - 1, 40)]);
        $roomIds[] = (int) $pdo->lastInsertId();
    }
    $housekeeping = $pdo->prepare("INSERT INTO room_housekeeping (room_id, status) VALUES (?, 'ready')");
    foreach ($roomIds as $roomId) $housekeeping->execute([$roomId]);

    $reservation = $pdo->prepare("INSERT INTO reservations (code, guest_id, room_id, check_in, check_out, adults, children, status, total_amount) VALUES (:code, :guest, :room, :check_in, :check_out, 2, 0, 'confirmed', 100.00)");
    $start = new DateTimeImmutable('+30 days');
    for ($i = 0; $i < 10000; $i++) {
        $roomIndex = $i % 200;
        $slot = intdiv($i, 200);
        $checkIn = $start->modify('+' . ($slot * 7 + ($roomIndex % 7)) . ' days');
        $reservation->execute([
            'code' => sprintf('B%07d', $i + 1), 'guest' => $guestId, 'room' => $roomIds[$roomIndex],
            'check_in' => $checkIn->format('Y-m-d'), 'check_out' => $checkIn->modify('+1 day')->format('Y-m-d'),
        ]);
    }

    $target = $start->modify('+180 days');
    $repository = new AvailabilityRepository($pdo);
    $repository->search($target->format('Y-m-d'), $target->modify('+2 days')->format('Y-m-d'), 2);
    $samples = [];
    for ($i = 0; $i < 30; $i++) {
        $before = hrtime(true);
        $repository->search($target->format('Y-m-d'), $target->modify('+2 days')->format('Y-m-d'), 2);
        $samples[] = (hrtime(true) - $before) / 1_000_000;
    }
    sort($samples);
    printf("MariaDB/MySQL: %s\nDhoma fizike: %d\nRezervime: %d\nKërkime: %d\nMedian: %.2f ms\nP95: %.2f ms\n",
        $pdo->query('SELECT VERSION()')->fetchColumn(),
        (int) $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn(),
        (int) $pdo->query('SELECT COUNT(*) FROM reservations')->fetchColumn(),
        count($samples), $samples[(int) floor((count($samples) - 1) * 0.50)], $samples[(int) ceil((count($samples) - 1) * 0.95)],
    );
    fwrite(STDOUT, "Databaza benchmark: {$database}. Fshije vetëm pasi të verifikosh emrin e saj.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Benchmark dështoi: ' . $exception->getMessage() . "\n");
    exit(1);
}
