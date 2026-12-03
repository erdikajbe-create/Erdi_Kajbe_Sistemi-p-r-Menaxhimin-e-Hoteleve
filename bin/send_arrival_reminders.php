<?php

declare(strict_types=1);

use HotelHub\Core\Database;
use HotelHub\Repositories\ArrivalReminderRepository;
use HotelHub\Services\ArrivalReminderService;
use HotelHub\Services\SmtpMailer;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['app']['timezone']);
$mailer = new SmtpMailer($config['smtp']);
if (!$mailer->isConfigured()) {
    fwrite(STDERR, "SMTP nuk është konfiguruar. Plotëso SMTP_HOST dhe SMTP_FROM në .env.\n");
    exit(2);
}
$pdo = Database::connect($config['database']);
$service = new ArrivalReminderService(
    new ArrivalReminderRepository($pdo),
    $mailer,
    (string) ($_ENV['HOTEL_ADDRESS'] ?? 'Hotel Erdi'),
);
$result = $service->sendDue();
fwrite(STDOUT, sprintf("Kujtesa të dërguara: %d; dështime: %d\n", $result['sent'], $result['failed']));
