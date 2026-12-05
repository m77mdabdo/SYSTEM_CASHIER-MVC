<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Config;
use App\Core\Http\Router;
use App\Core\I18n\Translator;
use App\Core\Security\Csrf;
use App\Core\Session\Session;
use App\Core\Support\Money;
use App\Modules\Auth\Services\Auth;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Users\Domain\User;

if (! function_exists('app')) {
    /**
     * @template T of object
     * @param class-string<T>|null $id
     * @return ($id is null ? Application : T)
     */
    function app(?string $id = null): mixed
    {
        $app = Application::instance();

        return $id === null ? $app : $app->container->get($id);
    }
}

if (! function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false) {
            return $default;
        }

        return match (strtolower((string) $value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => $value,
        };
    }
}

if (! function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return app(Config::class)->get($key, $default);
    }
}

if (! function_exists('e')) {
    /** HTML-escape any value for output in templates. */
    function e(mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (! function_exists('__')) {
    /** @param array<string, scalar|null> $replace */
    function __(string $key, array $replace = []): string
    {
        return app(Translator::class)->get($key, $replace);
    }
}

if (! function_exists('url')) {
    /** @param array<string, scalar> $query */
    function url(string $path = '', array $query = []): string
    {
        $url = rtrim((string) config('app.url'), '/') . '/' . ltrim($path, '/');
        $url = rtrim($url, '/') ?: '/';

        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }
}

if (! function_exists('route')) {
    /** @param array<string, string|int> $params */
    function route(string $name, array $params = []): string
    {
        return url(app(Router::class)->url($name, $params));
    }
}

if (! function_exists('asset')) {
    /** URL to a file in public/assets with a cache-busting version. */
    function asset(string $path): string
    {
        $file = app()->basePath . '/public/assets/' . ltrim($path, '/');
        $version = is_file($file) ? substr(md5((string) filemtime($file)), 0, 8) : '0';

        return url('assets/' . ltrim($path, '/')) . '?v=' . $version;
    }
}

if (! function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return app(Csrf::class)->token();
    }
}

if (! function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (! function_exists('old')) {
    function old(string $key, mixed $default = null): mixed
    {
        $old = app(Session::class)->get('old', []);

        return is_array($old) && array_key_exists($key, $old) ? $old[$key] : $default;
    }
}

if (! function_exists('error')) {
    /** First validation error for a field, or null. */
    function error(string $field): ?string
    {
        $errors = app(Session::class)->get('errors', []);

        return is_array($errors) && isset($errors[$field][0]) ? (string) $errors[$field][0] : null;
    }
}

if (! function_exists('flash')) {
    function flash(string $key): ?string
    {
        $value = app(Session::class)->get('flash.' . $key);

        return is_string($value) ? $value : null;
    }
}

if (! function_exists('auth')) {
    function auth(): ?User
    {
        return app(Auth::class)->user();
    }
}

if (! function_exists('can')) {
    function can(string $permission): bool
    {
        return auth()?->can($permission) ?? false;
    }
}

if (! function_exists('tenant')) {
    function tenant(): TenantContext
    {
        return app(TenantContext::class);
    }
}

if (! function_exists('money')) {
    /** 1150 → "11.50 ر.س" (currency label from the restaurant, translated). */
    function money(int $minor, bool $withCurrency = true): string
    {
        $formatted = Money::format($minor);
        if (! $withCurrency) {
            return $formatted;
        }
        $currency = tenant()->hasRestaurant() ? tenant()->restaurant()->currency : 'SAR';

        return $formatted . ' ' . __('currency.' . $currency);
    }
}

if (! function_exists('local_time')) {
    /** Format a UTC "Y-m-d H:i:s" value in the restaurant's time zone. */
    function local_time(?string $utc, string $format = 'Y-m-d H:i'): string
    {
        if ($utc === null || $utc === '') {
            return '';
        }
        $zone = tenant()->hasRestaurant() ? tenant()->restaurant()->timezone : 'Asia/Riyadh';

        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($zone))
            ->format($format);
    }
}

if (! function_exists('is_rtl')) {
    function is_rtl(): bool
    {
        return app(Translator::class)->direction() === 'rtl';
    }
}

if (! function_exists('active')) {
    /** "is-active" when the current path starts with $prefix (sidebar highlighting). */
    function active(string $prefix): string
    {
        $path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
        $base = app()->urlBasePath();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }

        return $path === $prefix || ($prefix !== '/' && str_starts_with($path, $prefix . '/')) ? 'is-active' : '';
    }
}

if (! function_exists('icon')) {
    /** Inline reference to an icon in the SVG sprite (decorative, hidden from screen readers). */
    function icon(string $name, string $class = ''): string
    {
        return '<svg class="icon ' . e($class) . '" aria-hidden="true" focusable="false"><use href="'
            . e(url('assets/img/icons.svg')) . '#i-' . e($name) . '"></use></svg>';
    }
}

if (! function_exists('json_script')) {
    /**
     * Data for JavaScript, as a non-executable JSON block (allowed by the CSP).
     *
     * @param array<string|int, mixed> $data
     */
    function json_script(string $id, array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return '<script type="application/json" id="' . e($id) . '">' . $json . '</script>';
    }
}

if (! function_exists('brand_css_url')) {
    function brand_css_url(): ?string
    {
        if (! tenant()->hasRestaurant()) {
            return null;
        }
        $r = tenant()->restaurant();

        return url('/brand/' . $r->id . '.css', ['v' => $r->brandVersion]);
    }
}

if (! function_exists('brand_logo_url')) {
    function brand_logo_url(?\App\Modules\Tenancy\Domain\Restaurant $restaurant = null): ?string
    {
        $restaurant ??= tenant()->hasRestaurant() ? tenant()->restaurant() : null;

        return $restaurant?->logoPath ? url('/brand/' . $restaurant->id . '/logo', ['v' => $restaurant->brandVersion]) : null;
    }
}

if (! function_exists('theme')) {
    /** "system" | "light" | "dark" for <html data-theme>. */
    function theme(): string
    {
        return auth()->theme ?? 'system';
    }
}

if (! function_exists('local_date_long')) {
    /** "Sunday, 6 December 2026" / "الأحد، ٦ ديسمبر ٢٠٢٦" style date in the restaurant's zone and current language. */
    function local_date_long(?string $utc = null): string
    {
        $zone = tenant()->hasRestaurant() ? tenant()->restaurant()->timezone : 'Asia/Riyadh';
        $date = (new DateTimeImmutable($utc ?? 'now', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($zone));
        if (! class_exists(IntlDateFormatter::class)) {
            return $date->format('Y-m-d');
        }
        $locale = app(\App\Core\I18n\Translator::class)->locale() === 'ar' ? 'ar-SA-u-nu-latn-ca-gregory' : 'en-GB';
        $formatter = new IntlDateFormatter($locale, IntlDateFormatter::FULL, IntlDateFormatter::NONE, $zone);

        return (string) $formatter->format($date);
    }
}
