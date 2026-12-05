<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use App\Modules\Orders\Services\ZatcaQr;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class ZatcaQrTest extends TestCase
{
    public function test_payload_matches_the_published_zatca_example(): void
    {
        $payload = (new ZatcaQr())->payload(
            'Bobs Records',
            '310122393500003',
            new DateTimeImmutable('2022-04-25 15:30:00', new DateTimeZone('UTC')),
            100000,
            15000,
        );

        $this->assertSame('AQxCb2JzIFJlY29yZHMCDzMxMDEyMjM5MzUwMDAwMwMUMjAyMi0wNC0yNVQxNTozMDowMFoEBzEwMDAuMDAFBjE1MC4wMA==', $payload);
    }

    public function test_arabic_seller_names_are_length_prefixed_in_bytes(): void
    {
        $qr = new ZatcaQr();
        $payload = $qr->payload('بيت الزعفران', '300000000000003', new DateTimeImmutable('2026-01-15 09:30:00', new DateTimeZone('UTC')), 3450, 450);

        $fields = ZatcaQr::decode($payload);
        $this->assertSame('بيت الزعفران', $fields[1]);
        $this->assertSame('300000000000003', $fields[2]);
        $this->assertSame('2026-01-15T09:30:00Z', $fields[3]);
        $this->assertSame('34.50', $fields[4]);
        $this->assertSame('4.50', $fields[5]);
    }

    public function test_it_renders_an_svg_data_uri(): void
    {
        $uri = (new ZatcaQr())->svgDataUri('AQxCb2Jz');

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        $this->assertStringContainsString('<svg', (string) base64_decode(substr($uri, strlen('data:image/svg+xml;base64,'))));
    }
}
