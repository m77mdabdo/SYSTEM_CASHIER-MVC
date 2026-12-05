<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use Closure;

/** Locale chosen in this session wins; Authenticate falls back to the user's / restaurant's language. */
final class SetLocale implements MiddlewareInterface
{
    public function __construct(private Session $session, private Translator $translator)
    {
    }

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $locale = $this->session->get('locale');
        if (is_string($locale)) {
            $this->translator->setLocale($locale);
        }

        $response = $next($request);
        $response->setHeader('Content-Language', $this->translator->locale());

        return $response;
    }
}
