<?php

declare(strict_types=1);

namespace HotelHub\Tests\Core;

use HotelHub\Core\SimplePdf;
use PHPUnit\Framework\TestCase;

final class SimplePdfTest extends TestCase
{
    public function testPdfCanBeRenderedWithoutSendingHeaders(): void
    {
        $pdf = SimplePdf::generate(['HotelHub', 'Offer #123', 'Total: 150.00 EUR']);
        self::assertStringStartsWith('%PDF-1.4', $pdf);
        self::assertStringContainsString('startxref', $pdf);
        self::assertStringContainsString('%%EOF', $pdf);
    }
}
