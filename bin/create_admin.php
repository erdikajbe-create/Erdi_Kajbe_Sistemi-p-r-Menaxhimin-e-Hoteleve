<?php
declare(strict_types=1);

use HotelHub\Core\Database;
use HotelHub\Repositories\UserRepository;

if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/config/config.php';
$pdo = Database::connect($config['database']);
$email = trim($argv[1] ?? '');
$password = (string) getenv('HOTELHUB_ADMIN_PASSWORD');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email)>150 || strlen($password)<12 || strlen($password)>72) {
    fwrite(STDERR, "Jepni emailin si argument dhe HOTELHUB_ADMIN_PASSWORD (12–72 bajtë) në mjedis.\n");
    exit(1);
}
if ($pdo->query("SELECT 1 FROM users WHERE role='admin' LIMIT 1")->fetchColumn()) {
    fwrite(STDERR, "Administratori ekziston.\n");
    exit(1);
}
(new UserRepository($pdo))->create('Administrator', $email, password_hash($password, PASSWORD_DEFAULT), 'admin');
