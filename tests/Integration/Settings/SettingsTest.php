<?php

declare(strict_types=1);

namespace Tests\Integration\Settings;

use App\Modules\Settings\Services\SettingsService;
use Tests\DatabaseTestCase;

final class SettingsTest extends DatabaseTestCase
{
    /** @return array<string, string> */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Saffron House', 'vat_number' => '310122393500003', 'phone' => '+966 11 222 3333',
            'address' => 'Olaya, Riyadh', 'currency' => 'SAR', 'tax_rate' => '15', 'prices_include_tax' => '1',
            'timezone' => 'Asia/Riyadh', 'day_cutoff_hour' => '4', 'locale' => 'ar', 'receipt_footer' => 'Thanks!', 'receipt_width' => '80',
        ];
    }

    public function test_owner_updates_settings_and_changes_are_audited(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->assertSame(200, $this->get('/settings')->status());
        $this->assertRedirectsTo('/settings', $this->post('/settings', $this->form(['tax_rate' => '5.5', 'prices_include_tax' => '0', 'day_cutoff_hour' => '6'])));

        $row = $this->db->selectOne('SELECT vat_number, tax_rate_bps, prices_include_tax, day_cutoff_hour, receipt_footer FROM restaurants WHERE id = ?', [$restaurant->id]);
        $this->assertSame(['vat_number' => '310122393500003', 'tax_rate_bps' => 550, 'prices_include_tax' => 0, 'day_cutoff_hour' => 6, 'receipt_footer' => 'Thanks!'], $row);
        $meta = json_decode((string) $this->db->scalar("SELECT meta FROM audit_logs WHERE action = 'settings.updated'"), true);
        $this->assertSame(550, $meta['tax_rate_bps']);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalid(): iterable
    {
        yield 'vat not starting with 3' => [['vat_number' => '110122393500003'], 'vat_number'];
        yield 'vat too short' => [['vat_number' => '31012239350003'], 'vat_number'];
        yield 'tax above 100' => [['tax_rate' => '101'], 'tax_rate'];
        yield 'tax 3 decimals' => [['tax_rate' => '15.125'], 'tax_rate'];
        yield 'unknown timezone' => [['timezone' => 'Mars/Base'], 'timezone'];
        yield 'cut-off too late' => [['day_cutoff_hour' => '12'], 'day_cutoff_hour'];
        yield 'unknown currency' => [['currency' => 'BTC'], 'currency'];
        yield 'unknown paper width' => [['receipt_width' => '72'], 'receipt_width'];
    }

    public function test_receipt_printer_settings_shape_the_receipt_and_the_pos(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'owner'));
        $item = $this->factory->item($restaurant, $this->factory->category($restaurant));
        $order = $this->postJson('/pos/orders', [
            'idempotency_key' => \App\Core\Support\Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'card', 'items' => [['id' => $item, 'qty' => 1]],
        ]);
        $id = (int) json_decode($order->content(), true)['id'];

        $receipt = $this->get("/orders/{$id}/receipt");
        $this->assertStringNotContainsString('receipt-58.css', $receipt->content());
        $this->assertSame('SAMEORIGIN', $receipt->header('X-Frame-Options'), 'The POS prints it in a hidden frame');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $receipt->header('Content-Security-Policy'));
        $this->assertSame('DENY', $this->get('/settings')->header('X-Frame-Options'), 'Every other page stays unframeable');
        $this->assertStringContainsString('"auto_print":false', $this->get('/pos')->content());

        $this->post('/settings', $this->form(['receipt_width' => '58', 'auto_print' => '1']));
        $this->assertSame(['receipt_width' => 58, 'auto_print' => 1], array_map('intval', $this->db->selectOne('SELECT receipt_width, auto_print FROM restaurants') ?? []));
        $this->assertStringContainsString('receipt-58.css', $this->get("/orders/{$id}/receipt")->content());
        $this->assertStringContainsString('"auto_print":true', $this->get('/pos')->content());
    }

    /** @param array<string, string> $override */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function test_invalid_settings_are_rejected(array $override, string $field): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->post('/settings', $this->form($override));

        $this->assertNotNull(error($field));
        $this->assertSame(1500, (int) $this->db->scalar('SELECT tax_rate_bps FROM restaurants'));
    }

    public function test_vat_number_rule(): void
    {
        $this->assertTrue(SettingsService::isValidVatNumber('300000000000003'));
        $this->assertFalse(SettingsService::isValidVatNumber('300000000000002'));
    }

    public function test_only_owners_manage_settings(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'manager'));

        $this->assertSame(403, $this->get('/settings')->status());
        $this->assertSame(403, $this->post('/settings', $this->form())->status());
    }

    public function test_new_tax_rate_applies_to_new_orders_only(): void
    {
        $restaurant = $this->factory->restaurant();
        $item = $this->factory->item($restaurant, $this->factory->category($restaurant), 'Tea', 1150);
        $this->actingAs($this->factory->user($restaurant, 'owner'));
        $this->postJson('/pos/orders', ['idempotency_key' => \App\Core\Support\Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'card', 'items' => [['id' => $item, 'qty' => 1]]]);

        $this->post('/settings', $this->form(['tax_rate' => '5']));
        $this->actingAs($this->factory->user($restaurant, 'owner'));
        $this->postJson('/pos/orders', ['idempotency_key' => \App\Core\Support\Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'card', 'items' => [['id' => $item, 'qty' => 1]]]);

        $this->assertSame([1500, 500], array_map('intval', array_column($this->db->select('SELECT tax_rate_bps FROM orders ORDER BY id'), 'tax_rate_bps')));
    }

    public function test_the_thermal_printer_gets_the_same_receipt_as_json_and_drawer_opens_are_logged(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->db->execute('UPDATE restaurants SET vat_number = ? WHERE id = ?', ['310122393500003', $restaurant->id]);
        $this->actingAs($this->factory->user($restaurant, 'cashier'));
        $item = $this->factory->item($restaurant, $this->factory->category($restaurant), 'Shawarma', 1150);
        $order = json_decode($this->postJson('/pos/orders', [
            'idempotency_key' => \App\Core\Support\Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'cash', 'paid' => '50',
            'items' => [['id' => $item, 'qty' => 2]],
        ])->content(), true);
        $this->assertSame(2300, $order['cash_minor']);

        $data = json_decode($this->get("/orders/{$order['id']}/receipt.json", [], ['Accept' => 'application/json'])->content(), true);
        $this->assertSame(80, $data['width']);
        $this->assertSame('#' . str_pad((string) $order['number'], 3, '0', STR_PAD_LEFT), $data['big']);
        $this->assertSame([['name' => 'Shawarma', 'detail' => '', 'qty' => 2, 'total' => '23.00']], $data['lines']);
        $this->assertTrue($data['cash']);
        $fields = \App\Modules\Orders\Services\ZatcaQr::decode($data['qr']);
        $this->assertSame(['310122393500003', '23.00'], [$fields[2], $fields[4]], 'Same QR as the printed page');
        $this->assertContains(['Change', '27.00', false], $data['totals']);

        $this->assertSame(200, $this->postJson('/pos/drawer', ['reason' => 'no sale'])->status());
        $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'drawer.opened'"));

        $this->actingAs($this->factory->user($this->factory->restaurant(['slug' => 'other']), 'owner'));
        $this->assertSame(404, $this->get("/orders/{$order['id']}/receipt.json", [], ['Accept' => 'application/json'])->status());
    }
}
