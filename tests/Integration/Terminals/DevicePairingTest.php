<?php

declare(strict_types=1);

namespace Tests\Integration\Terminals;

use App\Modules\Terminals\Services\TerminalService;
use App\Modules\Tenancy\Domain\Restaurant;
use Tests\DatabaseTestCase;

final class DevicePairingTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($this->restaurant, 'manager'));
    }

    /** Pair through the HTTP flow and keep the cookie like a browser would. */
    private function pair(string $name = 'Front counter', ?int $registerId = null): string
    {
        $response = $this->post('/devices/pair', ['name' => $name, 'register_id' => (string) $registerId]);
        $this->assertRedirectsTo('/devices', $response);
        $cookie = $response->cookie(TerminalService::COOKIE) ?? $this->fail('No device cookie was set.');
        $this->cookies[TerminalService::COOKIE] = $cookie->value;

        return $cookie->value;
    }

    public function test_manager_pairs_a_device_and_only_a_hash_of_the_token_is_stored(): void
    {
        $this->assertRedirectsTo('/devices', $this->post('/devices/registers', ['name' => 'Main drawer']));
        $registerId = (int) $this->db->scalar('SELECT id FROM registers');

        $value = $this->pair('Front counter', $registerId);
        $cookie = $this->post('/devices/pair', ['name' => 'Again'])->cookie(TerminalService::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->httpOnly);
        $this->assertSame('Lax', $cookie->sameSite);

        [$id, $token] = explode('.', $value);
        $row = $this->db->selectOne('SELECT register_id, token_hash FROM devices WHERE id = ?', [(int) $id]);
        $this->assertSame($registerId, (int) $row['register_id']);
        $this->assertSame(hash('sha256', $token), $row['token_hash']);
        $this->assertStringNotContainsString($token, (string) json_encode($this->db->select('SELECT * FROM devices')));
        $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'device.paired' AND subject_id = ?", [(int) $id]));

        $page = $this->get('/devices')->content();
        $this->assertStringContainsString('Front counter', $page);
    }

    public function test_a_revoked_or_forged_cookie_is_not_a_device(): void
    {
        $value = $this->pair();
        $service = $this->make(TerminalService::class);
        $request = fn (string $cookie) => \App\Core\Http\Request::create('GET', '/lock')->withCookies([TerminalService::COOKIE => $cookie]);

        $this->assertNotNull($service->current($request($value)));
        [$id, $token] = explode('.', $value);
        $this->assertNull($service->current($request(($id + 1) . '.' . $token)), 'Token bound to its device id');
        $this->assertNull($service->current($request($id . '.' . str_repeat('a', 64))));
        $this->assertNull($service->current($request('garbage')));

        $this->assertRedirectsTo('/devices', $this->post("/devices/{$id}/revoke"));
        $this->assertNull($service->current($request($value)));
    }

    public function test_devices_and_registers_of_another_restaurant_are_out_of_reach(): void
    {
        $other = $this->factory->restaurant(['slug' => 'other']);
        $this->db->execute("INSERT INTO registers (restaurant_id, name) VALUES (?, 'Theirs')", [$other->id]);
        $theirRegister = (int) $this->db->scalar('SELECT id FROM registers');
        $this->db->execute(
            "INSERT INTO devices (restaurant_id, name, token_hash, created_at) VALUES (?, 'Their tablet', ?, NOW())",
            [$other->id, hash('sha256', 'x')],
        );
        $theirDevice = (int) $this->db->scalar('SELECT id FROM devices');

        $this->assertSame(404, $this->post("/devices/{$theirDevice}/revoke")->status());
        $this->assertSame(404, $this->post("/devices/registers/{$theirRegister}", ['name' => 'Mine'])->status());
        $this->post('/devices/pair', ['name' => 'Sneaky', 'register_id' => (string) $theirRegister]);
        $this->assertNotNull(error('register_id'));
        $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM devices WHERE name = 'Sneaky'"));
        $this->assertStringNotContainsString('Their tablet', $this->get('/devices')->content());
    }

    public function test_register_names_are_unique_per_restaurant(): void
    {
        $this->post('/devices/registers', ['name' => 'Main drawer']);
        $this->post('/devices/registers', ['name' => 'Main drawer']);

        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM registers'));
        $this->assertNotNull(error('name'));
    }

    public function test_cashiers_cannot_manage_devices(): void
    {
        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));

        $this->assertSame(403, $this->get('/devices')->status());
        $this->assertSame(403, $this->post('/devices/pair', ['name' => 'Mine'])->status());
    }
}
