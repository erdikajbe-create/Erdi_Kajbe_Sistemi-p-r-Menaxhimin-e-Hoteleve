<?php
declare(strict_types=1);

use HotelHub\Core\Database;
use HotelHub\Services\RefundService;
use HotelHub\Services\StripeClient;

if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['app']['timezone']);
$service = new RefundService(Database::connect($config['database']));
exit($service->process(new StripeClient($config['stripe']['secret_key'])) ? 1 : 0);
