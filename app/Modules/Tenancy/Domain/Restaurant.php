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
        public readonly ?string $accentColor = null,
        public readonly ?string $logoPath = null,
        public readonly int $brandVersion = 1,
        public readonly int $dayCutoffHour = 4,
        public readonly int $receiptWidth = 80,
        public readonly bool $autoPrint = false,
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
            isset($row['accent_color']) ? (string) $row['accent_color'] : null,
            isset($row['logo_path']) ? (string) $row['logo_path'] : null,
            (int) ($row['brand_version'] ?? 1),
            (int) ($row['day_cutoff_hour'] ?? 4),
            (int) ($row['receipt_width'] ?? 80) === 58 ? 58 : 80,
            (bool) ($row['auto_print'] ?? false),
        );
    }

    /**
     * The trading day an instant belongs to. Orders after midnight but before
     * the cut-off hour count towards the previous day (late-night trade).
     */
    public function businessDate(\DateTimeImmutable $instant): string
    {
        return $instant
            ->setTimezone(new \DateTimeZone($this->timezone))
            ->modify('-' . $this->dayCutoffHour . ' hours')
            ->format('Y-m-d');
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr(trim($this->name), 0, 1));
    }

    /** "15.00" for 1500 basis points. */
    public function taxRatePercent(): string
    {
        return rtrim(rtrim(number_format($this->taxRateBps / 100, 2, '.', ''), '0'), '.');
    }
}
