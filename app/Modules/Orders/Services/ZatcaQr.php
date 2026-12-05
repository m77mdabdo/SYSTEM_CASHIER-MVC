<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Support\Money;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use DateTimeInterface;

/**
 * ZATCA (Saudi e-invoicing, phase 1) simplified-invoice QR code:
 * TLV-encoded seller name, VAT number, timestamp, total and VAT, base64.
 */
final class ZatcaQr
{
    public function payload(string $sellerName, string $vatNumber, DateTimeInterface $issuedAt, int $totalMinor, int $vatMinor): string
    {
        $fields = [
            1 => $sellerName,
            2 => $vatNumber,
            3 => $issuedAt->format('Y-m-d\TH:i:s\Z'),
            4 => Money::toDecimal($totalMinor),
            5 => Money::toDecimal($vatMinor),
        ];

        $tlv = '';
        foreach ($fields as $tag => $value) {
            $length = strlen($value);
            if ($length > 255) {
                $value = mb_strcut($value, 0, 255, 'UTF-8');
                $length = strlen($value);
            }
            $tlv .= chr($tag) . chr($length) . $value;
        }

        return base64_encode($tlv);
    }

    /** @return array<int, string> tag => value (used by tests and support tools) */
    public static function decode(string $payload): array
    {
        $bytes = (string) base64_decode($payload, true);
        $fields = [];
        for ($i = 0, $n = strlen($bytes); $i + 2 <= $n;) {
            $tag = ord($bytes[$i]);
            $length = ord($bytes[$i + 1]);
            $fields[$tag] = substr($bytes, $i + 2, $length);
            $i += 2 + $length;
        }

        return $fields;
    }

    /** data: URI of an SVG QR image (allowed by the CSP's img-src data:). */
    public function svgDataUri(string $payload): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => true,
            'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
            'addQuietzone' => true,
            'svgAddXmlHeader' => false,
        ]);

        return (new QRCode($options))->render($payload);
    }
}
