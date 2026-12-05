<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\JsonResponse;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Logging\Logger;
use App\Core\Session\Session;
use App\Core\Validation\ValidationException;
use App\Core\View\View;
use Throwable;

/**
 * Turns any exception into a response: JSON for API calls, a redirect back
 * with errors for invalid forms, a friendly error page otherwise.
 */
final class Handler
{
    private const HIDDEN_INPUT = ['password', 'password_confirmation', 'current_password', '_token'];

    public function __construct(
        private View $view,
        private Translator $translator,
        private Session $session,
        private Logger $logger,
        private bool $debug,
        private string $baseUrl,
    ) {
    }

    public function render(Request $request, Throwable $e): Response
    {
        if ($e instanceof ValidationException) {
            return $this->invalid($request, $e->errors(), $e->input());
        }

        if ($e instanceof DomainException) {
            $message = $this->translator->get($e->translationKey(), $e->replace());

            return $this->invalid($request, [$e->field() ?? 'general' => [$message]], $request->all(), $message);
        }

        $status = $e instanceof HttpException ? $e->statusCode() : 500;
        $headers = $e instanceof HttpException ? $e->headers() : [];

        if ($status >= 500) {
            $this->logger->error($e->getMessage(), [
                'exception' => $e::class,
                'file' => $e->getFile() . ':' . $e->getLine(),
                'method' => $request->method(),
                'path' => $request->path(),
            ]);
        }

        $message = $this->translator->get("errors.{$status}");
        if ($e instanceof TooManyRequestsException) {
            $message = $this->translator->get('auth.throttle', ['minutes' => (int) ceil($e->retryAfter() / 60)]);
        }

        if ($request->wantsJson()) {
            $payload = ['message' => $message];
            if ($this->debug && $status >= 500) {
                $payload['debug'] = ['exception' => $e::class, 'error' => $e->getMessage(), 'at' => $e->getFile() . ':' . $e->getLine()];
            }

            return new JsonResponse($payload, $status, $headers);
        }

        // Expired CSRF token on a form: send the user back with a hint instead of a dead end.
        if ($e instanceof TokenMismatchException && $request->referer() !== null) {
            $this->session->flash('flash.error', $message);

            return new RedirectResponse($this->safeBack($request), 303);
        }

        try {
            $html = $this->view->render('errors/error', [
                'status' => $status,
                'message' => $message,
                'debug' => $this->debug && $status >= 500 ? $e : null,
            ]);
        } catch (Throwable) {
            $html = '<h1>' . $status . '</h1>';
        }

        return new Response($html, $status, $headers);
    }

    /**
     * @param array<string, list<string>> $errors
     * @param array<string, mixed>        $input
     */
    private function invalid(Request $request, array $errors, array $input, ?string $message = null): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse([
                'message' => $message ?? $this->translator->get('errors.422'),
                'errors' => $errors,
            ], 422);
        }

        $this->session->flash('errors', $errors);
        $this->session->flash('old', array_diff_key($input, array_flip(self::HIDDEN_INPUT)));
        if ($message !== null) {
            $this->session->flash('flash.error', $message);
        }

        return new RedirectResponse($this->safeBack($request), 303);
    }

    /** Redirect only to our own origin, never to a foreign Referer. */
    private function safeBack(Request $request): string
    {
        $referer = (string) $request->referer();

        return ($referer !== '' && str_starts_with($referer, $this->baseUrl . '/')) || $referer === $this->baseUrl
            ? $referer
            : $this->baseUrl . $request->path();
    }
}
