<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$projectRoot = dirname(__DIR__);

Dotenv::createImmutable($projectRoot)->safeLoad();

return [
    'app' => [
        'env' => $_ENV['APP_ENV'] ?? 'production',
        'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOL),
        'url' => $_ENV['APP_URL'] ?? 'http://localhost',
        'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Europe/Belgrade',
        'hotel_name' => $_ENV['HOTEL_NAME'] ?? 'Hotel Erdi',
    ],
    'database' => [
        'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
        'port' => $_ENV['DB_PORT'] ?? '3306',
        'database' => $_ENV['DB_DATABASE'] ?? 'hotelhub',
        'username' => $_ENV['DB_USERNAME'] ?? 'root',
        'password' => $_ENV['DB_PASSWORD'] ?? '',
    ],
    'openai' => [
        'api_key' => $_ENV['OPENAI_API_KEY'] ?? '',
        'model' => $_ENV['OPENAI_MODEL'] ?? 'gpt-4o-mini',
    ],
    'smtp' => [
        'host' => $_ENV['SMTP_HOST'] ?? '',
        'port' => (int) ($_ENV['SMTP_PORT'] ?? 587),
        'username' => $_ENV['SMTP_USERNAME'] ?? '',
        'password' => $_ENV['SMTP_PASSWORD'] ?? '',
        'encryption' => $_ENV['SMTP_ENCRYPTION'] ?? 'tls',
        'from' => $_ENV['SMTP_FROM'] ?? '',
        'from_name' => $_ENV['SMTP_FROM_NAME'] ?? 'Hotel Erdi',
    ],
    'stripe' => [
        'secret_key' => $_ENV['STRIPE_SECRET_KEY'] ?? '',
        'webhook_secret' => $_ENV['STRIPE_WEBHOOK_SECRET'] ?? '',
        'currency' => strtolower($_ENV['STRIPE_CURRENCY'] ?? 'eur'),
    ],
    'hotel' => [
        'name' => $_ENV['HOTEL_NAME'] ?? 'Hotel Erdi',
        'address' => $_ENV['HOTEL_ADDRESS'] ?? 'Hotel Erdi, Komuna e Dragashit, Kosovë',
        'lat' => (float) ($_ENV['HOTEL_LAT'] ?? 42.0625),
        'lng' => (float) ($_ENV['HOTEL_LNG'] ?? 20.653333),
        'phone' => $_ENV['HOTEL_PHONE'] ?? '045 957 115',
    ],
    'messaging' => [
        'twilio_account_sid' => $_ENV['TWILIO_ACCOUNT_SID'] ?? '',
        'twilio_auth_token' => $_ENV['TWILIO_AUTH_TOKEN'] ?? '',
        'twilio_from_sms' => $_ENV['TWILIO_FROM_SMS'] ?? '',
        'twilio_from_whatsapp' => $_ENV['TWILIO_FROM_WHATSAPP'] ?? '',
    ],
];
