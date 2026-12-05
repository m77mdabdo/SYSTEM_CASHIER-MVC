<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Core\Database\Connection;
use App\Core\I18n\Translator;
use App\Core\Security\PasswordHasher;
use App\Core\Support\Str;
use App\Core\Validation\ValidationException;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Users\Domain\Role;
use App\Modules\Users\Domain\User;
use App\Modules\Users\Repositories\UserRepository;

/**
 * Creates a ready-to-sell restaurant (tenant) with its owner in one transaction.
 */
final class OnboardingService
{
    private const DEFAULT_TABLES = 6;

    public function __construct(
        private Connection $db,
        private RestaurantRepository $restaurants,
        private UserRepository $users,
        private PasswordHasher $hasher,
        private Translator $translator,
    ) {
    }

    /**
     * @param array{restaurant_name: string, name: string, email: string, password: string, locale: string} $input
     */
    public function register(array $input): User
    {
        if ($this->users->emailTaken($input['email'])) {
            throw ValidationException::withMessage('email', $this->translator->get('auth.email_taken'), $input);
        }

        return $this->db->transaction(function () use ($input): User {
            $restaurantId = $this->restaurants->create([
                'name' => $input['restaurant_name'],
                'slug' => $this->uniqueSlug($input['restaurant_name']),
                'locale' => $input['locale'],
            ]);

            $userId = $this->users->create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password_hash' => $this->hasher->hash($input['password']),
                'role' => Role::Owner->value,
                'locale' => $input['locale'],
            ], $restaurantId);

            $this->seedDefaults($restaurantId, $input['locale']);

            return $this->users->findForSession($userId) ?? throw new \LogicException('Owner was not created.');
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        for ($i = 2; $this->restaurants->slugExists($slug); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    /** Starter categories and tables so the POS is usable immediately. */
    private function seedDefaults(int $restaurantId, string $locale): void
    {
        foreach (['main_dishes', 'sandwiches', 'drinks', 'desserts'] as $order => $key) {
            $this->db->insert(
                'INSERT INTO categories (restaurant_id, name, sort_order) VALUES (?, ?, ?)',
                [$restaurantId, $this->translator->get("onboarding.category_{$key}", [], $locale), $order],
            );
        }

        for ($n = 1; $n <= self::DEFAULT_TABLES; $n++) {
            $this->db->insert(
                'INSERT INTO dining_tables (restaurant_id, name, seats, sort_order) VALUES (?, ?, ?, ?)',
                [$restaurantId, $this->translator->get('onboarding.table_name', ['n' => $n], $locale), 4, $n],
            );
        }
    }
}
