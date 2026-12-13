<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Database\Connection;
use App\Core\Database\Migrator;
use App\Core\Exceptions\Handler;
use App\Core\Http\Kernel;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\Router;
use App\Core\I18n\Translator;
use App\Core\Logging\Logger;
use App\Core\Mail\ArrayMailer;
use App\Core\Mail\LogMailer;
use App\Core\Mail\Mailer;
use App\Core\Mail\SmtpMailer;
use App\Core\Session\DatabaseSessionHandler;
use App\Core\Session\Session;
use App\Core\Support\Clock;
use App\Core\Support\SystemClock;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\Authorize;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\StartSession;
use App\Http\Middleware\VerifyCsrfToken;
use Dotenv\Dotenv;

final class Application
{
    private static ?self $instance = null;

    public readonly Container $container;

    public readonly Config $config;

    /**
     * @param array<string, mixed> $overrides config values to force (tests)
     */
    private function __construct(public readonly string $basePath, array $overrides = [])
    {
        if (is_file($basePath . '/.env')) {
            Dotenv::createImmutable($basePath)->safeLoad();
        }

        $this->config = Config::fromDirectory($basePath . '/config');
        foreach ($overrides as $key => $value) {
            $this->config->set($key, $value);
        }

        $this->container = new Container();
        $this->container->instance(self::class, $this);
        $this->container->instance(Container::class, $this->container);
        $this->container->instance(Config::class, $this->config);

        date_default_timezone_set('UTC');
        $this->registerServices();
        $this->registerModules();
    }

    /** @param array<string, mixed> $overrides */
    public static function boot(string $basePath, array $overrides = []): self
    {
        return self::$instance = new self(rtrim($basePath, '/'), $overrides);
    }

    public static function instance(): self
    {
        return self::$instance ?? throw new \RuntimeException('Application has not been booted.');
    }

    public function handle(Request $request): Response
    {
        return $this->container->get(Kernel::class)->handle($request);
    }

    /** Path part of APP_URL, e.g. "/pos" for http://localhost/pos. */
    public function urlBasePath(): string
    {
        return rtrim((string) parse_url((string) $this->config->get('app.url'), PHP_URL_PATH), '/');
    }

    private function registerServices(): void
    {
        $c = $this->container;
        $config = $this->config;
        $base = $this->basePath;

        $c->singleton(Clock::class, SystemClock::class);
        $c->singleton(Router::class);
        $c->singleton(Connection::class, fn () => new Connection($config->get('database')));
        $c->singleton(Migrator::class, fn (Container $c) => new Migrator($c->get(Connection::class), $base . '/database/migrations'));
        $c->singleton(Logger::class, fn (Container $c) => new Logger($base . '/storage/logs', $c->get(Clock::class)));
        $c->singleton(Translator::class, fn () => new Translator(
            $base . '/lang',
            (string) $config->get('app.locale', 'ar'),
            (string) $config->get('app.fallback_locale', 'en'),
            (array) $config->get('app.locales', ['ar', 'en']),
        ));
        $c->bind(Validator::class);
        $c->singleton(Mailer::class, fn (Container $c) => match ($config->get('mail.driver')) {
            'smtp' => new SmtpMailer((array) $config->get('mail')),
            'array' => new ArrayMailer(),
            default => new LogMailer($base . '/storage/logs/mail.log', $c->get(Clock::class)),
        });
        $c->singleton(View::class, fn () => new View($base . '/resources/views'));
        $c->singleton(Session::class, fn (Container $c) => new Session(
            $config->get('session.driver') === 'database' ? new DatabaseSessionHandler($c->get(Connection::class)) : null,
        ));
        $c->singleton(Handler::class, fn (Container $c) => new Handler(
            $c->get(View::class),
            $c->get(Translator::class),
            $c->get(Session::class),
            $c->get(Logger::class),
            (bool) $config->get('app.debug', false),
            (string) $config->get('app.url'),
        ));
        $c->singleton(Kernel::class, fn (Container $c) => new Kernel(
            $c,
            $c->get(Router::class),
            $c->get(Handler::class),
            [SecurityHeaders::class, StartSession::class, SetLocale::class, VerifyCsrfToken::class],
            ['auth' => Authenticate::class, 'guest' => RedirectIfAuthenticated::class, 'can' => Authorize::class],
        ));
    }

    /**
     * Each module may ship a bindings.php (interface → implementation) and a
     * routes.php. Modules are discovered from app/Modules/* in name order.
     */
    private function registerModules(): void
    {
        $router = $this->container->get(Router::class);
        $modules = glob($this->basePath . '/app/Modules/*', GLOB_ONLYDIR) ?: [];
        sort($modules);

        foreach ($modules as $module) {
            if (is_file($module . '/bindings.php')) {
                (require $module . '/bindings.php')($this->container);
            }
        }
        if (is_file($this->basePath . '/app/Http/routes.php')) {
            (require $this->basePath . '/app/Http/routes.php')($router);
        }
        foreach ($modules as $module) {
            if (is_file($module . '/routes.php')) {
                (require $module . '/routes.php')($router);
            }
        }
    }
}
