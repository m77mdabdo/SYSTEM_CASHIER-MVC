<?php

declare(strict_types=1);

namespace App\Modules\Settings\Services;

use App\Core\Database\Connection;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Tenancy\TenantContext;

final class SettingsService
{
    public const CURRENCIES = ['SAR', 'AED', 'KWD', 'BHD', 'QAR', 'EGP', 'USD'];

    public function __construct(
        private RestaurantRepository $restaurants,
        private TenantContext $tenant,
        private AuditLogger $audit,
        private Connection $db,
    ) {
    }

    /** ZATCA VAT registration numbers: 15 digits, first and last digit 3. */
    public static function isValidVatNumber(string $value): bool
    {
        return preg_match('/^3\d{13}3$/', $value) === 1;
    }

    /**
     * @param array{name: string, vat_number: ?string, phone: ?string, address: ?string, currency: string,
     *              tax_rate_bps: int, prices_include_tax: bool, timezone: string, day_cutoff_hour: int, locale: string, receipt_footer: ?string,
     *              receipt_width: int, auto_print: bool} $data
     */
    public function update(array $data): void
    {
        $current = $this->tenant->restaurant();
        $before = [
            'name' => $current->name, 'vat_number' => $current->vatNumber, 'phone' => $current->phone,
            'address' => $current->address, 'currency' => $current->currency, 'tax_rate_bps' => $current->taxRateBps,
            'prices_include_tax' => $current->pricesIncludeTax, 'timezone' => $current->timezone,
            'day_cutoff_hour' => $current->dayCutoffHour,
            'locale' => $current->locale, 'receipt_footer' => $current->receiptFooter,
            'receipt_width' => $current->receiptWidth, 'auto_print' => $current->autoPrint,
        ];

        $changed = [];
        foreach ($before as $key => $value) {
            if ($value !== $data[$key]) {
                $changed[$key] = is_bool($data[$key]) ? (int) $data[$key] : $data[$key];
            }
        }
        if ($changed === []) {
            return;
        }

        $this->db->transaction(function () use ($current, $changed): void {
            $this->restaurants->update($current->id, $changed);
            // Tax and pricing changes affect every receipt from now on: keep a trail.
            $this->audit->log('settings.updated', 'restaurant', $current->id, $changed);
        });

        $this->tenant->set($this->restaurants->find($current->id) ?? $current);
    }
}
