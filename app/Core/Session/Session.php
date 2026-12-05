<?php

declare(strict_types=1);

namespace App\Core\Session;

/**
 * Session facade over $_SESSION (native mode) or a plain array (tests / CLI).
 *
 * Flash data lives for exactly one following request: StartSession calls
 * ageFlashData() after the response is built.
 */
final class Session
{
    /** @var array<string, mixed> */
    private array $fallback = [];

    private bool $native = false;

    private bool $started = false;

    public function __construct(private ?\SessionHandlerInterface $handler = null)
    {
    }

    /** @param array{cookie: string, lifetime: int, secure: bool, path: string} $options */
    public function startNative(array $options): void
    {
        if ($this->started) {
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            if ($this->handler !== null) {
                session_set_save_handler($this->handler, true);
            }
            session_name($options['cookie']);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $options['path'],
                'secure' => $options['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            ini_set('session.use_strict_mode', '1');
            ini_set('session.gc_maxlifetime', (string) ($options['lifetime'] * 60));
            session_start();
        }

        $this->native = true;
        $this->started = true;
        $this->enforceIdleTimeout($options['lifetime']);
    }

    /** Array-backed session for tests and CLI. */
    public function startArray(): void
    {
        $this->started = true;
        $this->native = false;
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->store()[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->store());
    }

    public function put(string $key, mixed $value): void
    {
        $store = &$this->storeRef();
        $store[$key] = $value;
    }

    public function forget(string $key): void
    {
        $store = &$this->storeRef();
        unset($store[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function flash(string $key, mixed $value): void
    {
        $this->put($key, $value);
        $new = $this->get('_flash.new', []);
        $new[] = $key;
        $this->put('_flash.new', array_values(array_unique($new)));
    }

    /** Called once per request after the response: drop last request's flash, keep this one's. */
    public function ageFlashData(): void
    {
        foreach ($this->get('_flash.old', []) as $key) {
            $this->forget($key);
        }
        $this->put('_flash.old', $this->get('_flash.new', []));
        $this->put('_flash.new', []);
    }

    /** New session id, same data (call on login to stop session fixation). */
    public function regenerate(): void
    {
        if ($this->native && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $this->forget('_token');
    }

    /** Destroy all data and issue a new id (logout). */
    public function invalidate(): void
    {
        $store = &$this->storeRef();
        $store = [];
        $this->regenerate();
    }

    public function token(): string
    {
        $token = $this->get('_token');
        if (! is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->put('_token', $token);
        }

        return $token;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->store();
    }

    private function enforceIdleTimeout(int $lifetimeMinutes): void
    {
        $now = time();
        $last = (int) $this->get('_last_activity', $now);
        if ($now - $last > $lifetimeMinutes * 60) {
            $this->invalidate();
        }
        $this->put('_last_activity', $now);
    }

    /** @return array<string, mixed> */
    private function store(): array
    {
        return $this->native ? ($_SESSION ?? []) : $this->fallback;
    }

    /** @return array<string, mixed> */
    private function &storeRef(): array
    {
        if ($this->native) {
            return $_SESSION;
        }

        return $this->fallback;
    }
}
