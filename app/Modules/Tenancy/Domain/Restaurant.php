<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Domain;

final class Restaurant
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly ?string $vatNumber,
        public readonly ?string $phone,
        public readonly ?string $address,
        public readonly string $currency,
        public readonly int $taxRateBps,
        public readonly bool $pricesIncludeTax,
        public readonly string $timezone,
        public readonly string $locale,
        public readonly ?string $receiptFooter,
        public readonly int $kitchenVersion,
        public readonly bool $isActive,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['slug'],
            $row['vat_number'] !== null ? (string) $row['vat_number'] : null,
            $row['phone'] !== null ? (string) $row['phone'] : null,
            $row['address'] !== null ? (string) $row['address'] : null,
            (string) $row['currency'],
            (int) $row['tax_rate_bps'],
            (bool) $row['prices_include_tax'],
            (string) $row['timezone'],
            (string) $row['locale'],
            $row['receipt_footer'] !== null ? (string) $row['receipt_footer'] : null,
            (int) $row['kitchen_version'],
            (bool) $row['is_active'],
        );
    }

    /** "15.00" for 1500 basis points. */
    public function taxRatePercent(): string
    {
        return rtrim(rtrim(number_format($this->taxRateBps / 100, 2, '.', ''), '0'), '.');
    }
}
