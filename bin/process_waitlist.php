<?php

declare(strict_types=1);

use HotelHub\Core\Database;
use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Repositories\WaitlistRepository;
use HotelHub\Services\SmtpMailer;
use HotelHub\Services\WaitlistNotificationService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['app']['timezone']);
$pdo = Database::connect($config['database']);
$service = new WaitlistNotificationService(
    new WaitlistRepository($pdo),
    new SmtpMailer($config['smtp']),
    new AvailabilityRepository($pdo),
);
$reservations = new \HotelHub\Services\ReservationService(
    $pdo, new \HotelHub\Repositories\ReservationRepository($pdo), new \HotelHub\Repositories\RoomRepository($pdo),
    new \HotelHub\Repositories\GuestRepository($pdo), new \HotelHub\Repositories\ServiceRepository($pdo),
    auditLogs: new \HotelHub\Repositories\AuditLogRepository($pdo), waitlistNotifications: $service,
);
fwrite(STDOUT, 'Rezervime të skaduara: ' . $reservations->expirePending() . "\n");
fwrite(STDOUT, 'U avancuan ofertat e listës së pritjes: ' . $service->advanceExpiredOffers() . "\n");
