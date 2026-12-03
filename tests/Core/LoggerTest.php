<?php

declare(strict_types=1);

namespace HotelHub\Tests\Core;

use HotelHub\Core\Logger;
use PHPUnit\Framework\TestCase;

final class LoggerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = dirname(__DIR__, 2) . '/.phpunit.cache/logger-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testWritesStructuredJsonLinesAndAppendsByLevel(): void
    {
        $logger = new Logger($this->directory);
        $logger->info('Reservation created', ['reservation_id' => 42]);
        $logger->error('Email delivery failed', ['exception' => 'RuntimeException']);

        $path = $this->directory . '/hotelhub-' . date('Y-m-d') . '.log';
        self::assertFileExists($path);
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($lines);
        self::assertCount(2, $lines);

        $records = array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), $lines);
        self::assertSame(['info', 'error'], array_column($records, 'level'));
        self::assertSame('Reservation created', $records[0]['message']);
        self::assertSame(['reservation_id' => 42], $records[0]['context']);
        self::assertSame('RuntimeException', $records[1]['context']['exception']);
        self::assertNotFalse(strtotime($records[0]['timestamp']));
    }

    public function testIgnoresUnknownLevels(): void
    {
        (new Logger($this->directory))->log('unknown', 'not written');

        self::assertDirectoryDoesNotExist($this->directory);
    }
}