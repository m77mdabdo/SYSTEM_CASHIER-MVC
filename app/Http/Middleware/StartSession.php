<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Application;
use App\Core\Config;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Session\Session;
use Closure;

final class StartSession implements MiddlewareInterface
{
    public function __construct(private Session $session, private Config $config, private Application $app)
    {
    }

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        if (! $this->session->isStarted()) {
            if (PHP_SAPI === 'cli') {
                $this->session->startArray();
            } else {
                $this->session->startNative([
                    'cookie' => (string) $this->config->get('session.cookie', 'pos_session'),
                    'lifetime' => (int) $this->config->get('session.lifetime', 480),
                    'secure' => $request->isSecure(),
                    'path' => ($this->app->urlBasePath() ?: '') . '/',
                ]);
            }
        }

        $response = $next($request);
        $this->session->ageFlashData();

        return $response;
    }
}
