<?php

declare(strict_types=1);

namespace Database\Seeds;

use App\Core\Container;
use App\Core\Database\Connection;
use App\Core\Security\PasswordHasher;
use App\Core\Support\Clock;
use App\Core\Support\FrozenClock;
use App\Core\Support\Str;
use App\Modules\Auth\Services\Auth;
use App\Modules\Orders\Services\OrderService;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Users\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Demo restaurant with staff, an Arabic menu, tables and two weeks of
 * realistic order history placed through the real OrderService.
 *
 * Accounts (password Demo@12345): owner@ / manager@ / cashier@ / kitchen@demo.test
 * Every demo account also has the terminal PIN 2468 (pair a device under /devices).
 */
final class DemoSeeder
{
    public const PASSWORD = 'Demo@12345';
    public const PIN = '2468';
    public const SLUG = 'saffron-house';
    public const EMAIL_DOMAIN = '@demo.test';

    /** Regulars who order takeaway by phone (numbers are placeholders, not real lines). */
    private const REGULARS = [
        ['0500000101', 'أبو فيصل'], ['0500000102', 'عبدالله الشهري'], ['0500000103', 'ريم العتيبي'],
        ['0500000104', 'فهد الدوسري'], ['0500000105', 'منيرة الحربي'], ['0500000106', 'تركي المطيري'],
        ['0500000107', 'لمى الزهراني'], ['0500000108', 'سلطان الغامدي'],
    ];

    private const MENU = [
        'الأطباق الرئيسية' => [['كبسة دجاج', 3200], ['مندي لحم', 5800], ['مقلوبة', 3600], ['برياني دجاج', 3000], ['مشاوي مشكلة', 6500]],
        'السندويتشات' => [['شاورما دجاج', 1150], ['شاورما لحم', 1400], ['فلافل', 700], ['برجر لحم', 2200], ['زنجر', 1800]],
        'المقبلات' => [['حمص', 900], ['متبل', 900], ['سلطة فتوش', 1200], ['بطاطس مقلية', 800]],
        'المشروبات' => [['عصير برتقال طازج', 900], ['ليمون بالنعناع', 1000], ['قهوة عربية', 600], ['شاي', 400], ['مياه', 200]],
        'الحلويات' => [['كنافة', 1600], ['أم علي', 1400], ['بسبوسة', 900]],
    ];

    public function __construct(
        private Container $container,
        private Connection $db,
        private RestaurantRepository $restaurants,
        private UserRepository $users,
        private PasswordHasher $hasher,
        private TenantContext $tenant,
    ) {
    }

    /** @param callable(string): void $out */
    public function run(callable $out): void
    {
        if ($this->db->scalar("SELECT 1 FROM users WHERE email = 'owner@demo.test'") !== null) {
            $out('Demo data already present (owner@demo.test exists). Use migrate:fresh --seed to rebuild.');

            return;
        }

        $restaurantId = $this->restaurants->create(['name' => 'بيت الزعفران', 'slug' => self::SLUG, 'locale' => 'ar']);
        $this->restaurants->update($restaurantId, [
            'vat_number' => '300000000000003',
            'phone' => '+966 11 000 0000',
            'address' => 'الرياض، حي العليا',
            'receipt_footer' => 'شكرًا لزيارتكم — نسعد بخدمتكم دائمًا',
        ]);
        $restaurant = $this->restaurants->find($restaurantId) ?? throw new \LogicException();
        $this->tenant->set($restaurant);

        $hash = $this->hasher->hash(self::PASSWORD);
        $staff = [];
        foreach (['owner' => 'محمد عبده', 'manager' => 'سارة القحطاني', 'cashier' => 'أحمد علي', 'kitchen' => 'الشيف خالد'] as $role => $name) {
            $staff[$role] = $this->users->create(['name' => $name, 'email' => "{$role}@demo.test", 'password_hash' => $hash, 'role' => $role, 'locale' => 'ar'], $restaurantId);
        }
        $staff['cashier2'] = $this->users->create(['name' => 'نورة سعد', 'email' => 'cashier2@demo.test', 'password_hash' => $hash, 'role' => 'cashier', 'locale' => 'ar'], $restaurantId);
        $pinHash = $this->hasher->hash(self::PIN);
        foreach ($staff as $userId) {
            $this->users->setPin($userId, $pinHash);
        }
        $this->db->insert('INSERT INTO registers (restaurant_id, name) VALUES (?, ?)', [$restaurantId, 'الدرج الرئيسي']);

        $itemIds = [];
        $sort = 0;
        // Two stations: drinks and desserts go to the cold bar, everything else to the hot kitchen.
        $hot = $this->db->insert('INSERT INTO kitchen_stations (restaurant_id, name, sort_order) VALUES (?, ?, 1)', [$restaurantId, 'المطبخ الساخن']);
        $cold = $this->db->insert('INSERT INTO kitchen_stations (restaurant_id, name, sort_order) VALUES (?, ?, 2)', [$restaurantId, 'البار البارد']);
        $byName = [];
        foreach (self::MENU as $category => $items) {
            $station = in_array($category, ['المشروبات', 'الحلويات'], true) ? $cold : $hot;
            $categoryId = $this->db->insert('INSERT INTO categories (restaurant_id, station_id, name, sort_order) VALUES (?, ?, ?, ?)', [$restaurantId, $station, $category, $sort++]);
            foreach ($items as $i => [$name, $price]) {
                $itemIds[] = $byName[$name] = $this->db->insert(
                    'INSERT INTO menu_items (restaurant_id, category_id, sku, name, price_minor, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
                    [$restaurantId, $categoryId, sprintf('D%02d%02d', $sort, $i + 1), $name, $price, $i],
                );
            }
        }

        $tableIds = [];
        for ($n = 1; $n <= 10; $n++) {
            $tableIds[] = $this->db->insert('INSERT INTO dining_tables (restaurant_id, name, seats, sort_order) VALUES (?, ?, ?, ?)', [$restaurantId, 'T' . $n, $n <= 6 ? 4 : 6, $n]);
        }
        $out('Restaurant, staff, ' . count($itemIds) . ' menu items and ' . count($tableIds) . ' tables created.');

        $count = $this->seedOrders($staff['cashier'], $itemIds, $tableIds);
        $out("{$count} orders created over the last 14 days.");
        $this->seedModifiers($restaurantId, $byName);
        $this->seedInventory($restaurantId, $byName, $staff['manager']);
        $out('Sign in with owner@demo.test / ' . self::PASSWORD);
    }

    /**
     * Rebuilds the demo restaurant from scratch, leaving every other restaurant alone.
     * Visitors share the demo accounts, so the live demo is put back to this state every night.
     *
     * @param callable(string): void $out
     */
    public function reset(callable $out): void
    {
        $id = $this->db->scalar('SELECT id FROM restaurants WHERE slug = ?', [self::SLUG]);
        if ($id !== null) {
            $this->db->transaction(function () use ($id): void {
                // menu_items -> categories is ON DELETE RESTRICT, so the items go first.
                $this->db->execute('DELETE FROM menu_items WHERE restaurant_id = ?', [(int) $id]);
                $this->db->execute('DELETE FROM restaurants WHERE id = ?', [(int) $id]);
            });
            $out('Old demo restaurant removed.');
        }
        // Demo logins left behind in another restaurant would block the seed.
        $this->db->execute('DELETE FROM users WHERE email LIKE ?', ['%' . self::EMAIL_DOMAIN]);
        $this->run($out);
    }

    /** @param array<string, int> $items menu item ids by name */
    private function seedModifiers(int $restaurantId, array $items): void
    {
        $groups = [
            'الحجم' => [1, 1, [['عادي', 0], ['كبير', 500]], ['شاورما دجاج', 'شاورما لحم', 'برجر لحم', 'زنجر']],
            'إضافات' => [0, 3, [['جبنة', 300], ['هالبينو', 200], ['صوص حار', 0], ['بطاطس داخل الساندويتش', 300]], ['شاورما دجاج', 'شاورما لحم', 'برجر لحم', 'زنجر', 'فلافل']],
            'بدون' => [0, 4, [['بدون بصل', 0], ['بدون مخلل', 0], ['بدون ثوم', 0], ['بدون طماطم', 0]], ['شاورما دجاج', 'شاورما لحم', 'برجر لحم', 'زنجر', 'فلافل']],
            'السكر' => [1, 1, [['بدون سكر', 0], ['سكر خفيف', 0], ['سكر عادي', 0]], ['عصير برتقال طازج', 'ليمون بالنعناع', 'شاي']],
        ];
        $order = 0;
        foreach ($groups as $name => [$min, $max, $options, $on]) {
            $groupId = $this->db->insert(
                'INSERT INTO modifier_groups (restaurant_id, name, min_select, max_select, sort_order) VALUES (?, ?, ?, ?, ?)',
                [$restaurantId, $name, $min, $max, ++$order],
            );
            foreach ($options as $i => [$option, $price]) {
                $this->db->insert(
                    'INSERT INTO modifiers (restaurant_id, modifier_group_id, name, price_minor, sort_order) VALUES (?, ?, ?, ?, ?)',
                    [$restaurantId, $groupId, $option, $price, $i],
                );
            }
            foreach ($on as $item) {
                $this->db->insert('INSERT INTO menu_item_modifier_groups (menu_item_id, modifier_group_id, sort_order) VALUES (?, ?, ?)', [$items[$item], $groupId, $order]);
            }
        }
    }

    /**
     * A few ingredients with recipes and a first delivery. Added after the past
     * orders, so stock starts from the delivery and moves with today's sales.
     *
     * @param array<string, int> $items menu item ids by name
     */
    private function seedInventory(int $restaurantId, array $items, int $managerId): void
    {
        // name => [unit, delivered, alert below, cost per kg / litre / piece in halalas, recipes (item => per portion)]
        $ingredients = [
            'دجاج متبّل' => ['g', 12_000, 3_000, 2_800, ['شاورما دجاج' => 120, 'زنجر' => 150]],
            'لحم متبّل' => ['g', 8_000, 2_000, 5_200, ['شاورما لحم' => 120, 'برجر لحم' => 150]],
            'خبز صاج' => ['pcs', 150, 40, 50, ['شاورما دجاج' => 1, 'شاورما لحم' => 1, 'فلافل' => 1]],
            'خبز برجر' => ['pcs', 25, 30, 120, ['برجر لحم' => 1, 'زنجر' => 1]],
            'برتقال' => ['g', 9_000, 4_000, 650, ['عصير برتقال طازج' => 350]],
        ];
        $now = date('Y-m-d H:i:s');
        foreach ($ingredients as $name => [$unit, $delivered, $low, $cost, $recipes]) {
            $id = $this->db->insert(
                'INSERT INTO ingredients (restaurant_id, name, unit, low_milli, cost_minor) VALUES (?, ?, ?, ?, ?)',
                [$restaurantId, $name, $unit, $low * 1000, $cost],
            );
            $this->db->execute('UPDATE ingredients SET stock_milli = ? WHERE id = ?', [$delivered * 1000, $id]);
            $this->db->insert(
                'INSERT INTO stock_movements (restaurant_id, ingredient_id, type, qty_milli, balance_milli, note, user_id, created_at)
                 VALUES (?, ?, \'purchase\', ?, ?, ?, ?, ?)',
                [$restaurantId, $id, $delivered * 1000, $delivered * 1000, 'المورّد', $managerId, $now],
            );
            foreach ($recipes as $item => $qty) {
                if (isset($items[$item])) {
                    $this->db->insert(
                        'INSERT INTO recipe_lines (menu_item_id, ingredient_id, restaurant_id, qty_milli) VALUES (?, ?, ?, ?)',
                        [$items[$item], $id, $restaurantId, $qty * 1000],
                    );
                }
            }
        }
    }

    /**
     * @param list<int> $itemIds
     * @param list<int> $tableIds
     */
    private function seedOrders(int $cashierId, array $itemIds, array $tableIds): int
    {
        mt_srand(2026);
        $cashier = $this->users->findForSession($cashierId) ?? throw new \LogicException();
        $this->container->get(Auth::class)->setUser($cashier);

        $realClock = $this->container->get(Clock::class);
        $clock = new FrozenClock();
        $this->container->instance(Clock::class, $clock);
        $orders = $this->container->get(OrderService::class);

        $riyadh = new DateTimeZone('Asia/Riyadh');
        $today = new DateTimeImmutable('today', $riyadh);
        $count = 0;

        for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
            $day = $today->modify("-{$daysAgo} days");
            $perDay = $daysAgo === 0 ? 18 : mt_rand(35, 60) + ($day->format('N') >= 4 ? 15 : 0);
            for ($i = 0; $i < $perDay; $i++) {
                // Lunch and dinner peaks.
                $hour = mt_rand(0, 9) < 5 ? mt_rand(12, 15) : mt_rand(18, 23);
                $local = $day->setTime($hour, mt_rand(0, 59), mt_rand(0, 59));
                if ($daysAgo === 0) {
                    $local = (new DateTimeImmutable('now', $riyadh))->modify('-' . (($perDay - $i) * 4) . ' minutes');
                }
                $clock->set($local->setTimezone(new DateTimeZone('UTC')));

                $lines = [];
                foreach ((array) array_rand(array_flip($itemIds), mt_rand(1, 4)) as $itemId) {
                    $lines[] = ['id' => (int) $itemId, 'qty' => mt_rand(1, 10) > 8 ? 2 : 1];
                }
                $dineIn = mt_rand(0, 1) === 1;
                $card = mt_rand(0, 9) < 6;
                $regular = ! $dineIn && mt_rand(0, 9) < 4 ? self::REGULARS[array_rand(self::REGULARS)] : null;

                $order = $orders->place($cashier, [
                    'idempotency_key' => Str::uuid(),
                    'type' => $dineIn ? 'dine_in' : 'takeaway',
                    'dining_table_id' => $dineIn ? $tableIds[array_rand($tableIds)] : null,
                    'payments' => [['method' => $card ? 'card' : 'cash', 'amount_minor' => null]],
                    'customer_phone' => $regular[0] ?? null,
                    'customer_name' => $regular[1] ?? null,
                    'items' => $lines,
                ])['order'];
                $count++;

                $this->progress($orders, $order->id, $daysAgo === 0 ? $perDay - $i : 99, $clock);
            }
        }

        // A few tables still eating, and a pickup waiting to pay: what the floor looks like mid-service.
        foreach ([[1, 35, 4], [4, 18, 2], [6, 6, 5], [null, 3, null]] as [$table, $minutesAgo, $guests]) {
            $clock->set((new DateTimeImmutable('now'))->modify("-{$minutesAgo} minutes"));
            $lines = [];
            foreach ((array) array_rand(array_flip($itemIds), $table === null ? 2 : 4) as $itemId) {
                $lines[] = ['id' => (int) $itemId, 'qty' => 1];
            }
            $orders->place($cashier, [
                'idempotency_key' => Str::uuid(),
                'type' => $table === null ? 'takeaway' : 'dine_in',
                'dining_table_id' => $table === null ? null : $tableIds[$table],
                'guests' => $guests,
                'customer_name' => $table === null ? 'أبو فيصل' : null,
                'items' => $lines,
            ]);
            $count++;
        }

        $this->container->instance(Clock::class, $realClock);

        return $count;
    }

    /** Move older orders through the kitchen; keep the newest ones open for the kitchen display. */
    private function progress(OrderService $orders, int $orderId, int $age, FrozenClock $clock): void
    {
        if ($age > 6 && mt_rand(0, 40) === 0) {
            $manager = $this->db->scalar("SELECT id FROM users WHERE email = 'manager@demo.test'");
            $user = $this->users->findForSession((int) $manager) ?? throw new \LogicException();
            $this->container->get(Auth::class)->setUser($user);
            $orders->cancel($orderId, $user, 'طلب العميل الإلغاء');

            return;
        }

        $steps = match (true) {
            $age <= 2 => 0,
            $age <= 4 => 1,
            $age <= 6 => 2,
            default => 3,
        };
        for ($s = 0; $s < $steps; $s++) {
            $clock->advance('+' . mt_rand(3, 9) . ' minutes');
            $orders->advance($orderId);
        }
    }
}
