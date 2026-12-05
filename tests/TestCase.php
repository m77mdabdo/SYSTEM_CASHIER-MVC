<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Session\Session;
use App\Core\Support\Clock;
use App\Core\Support\FrozenClock;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected Application $app;

    protected FrozenClock $clock;

    /** @var array<string, string> cookies the "browser" sends with every request */
    protected array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = Application::boot(dirname(__DIR__));
        $this->clock = new FrozenClock('2026-01-15 09:30:00');
        $this->app->container->instance(Clock::class, $this->clock);
        $this->session()->startArray();
    }

    protected function session(): Session
    {
        return $this->app->container->get(Session::class);
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    protected function make(string $id): object
    {
        return $this->app->container->get($id);
    }

    /** @param array<string, mixed> $data */
    protected function get(string $uri, array $data = [], array $headers = []): Response
    {
        return $this->app->handle(Request::create('GET', $uri, $data, $headers)->withCookies($this->cookies));
    }

    /**
     * POST a form with a valid CSRF token unless one is given.
     *
     * @param array<string, mixed> $data
     */
    protected function post(string $uri, array $data = [], array $headers = []): Response
    {
        $data += ['_token' => $this->session()->token()];

        return $this->app->handle(Request::create('POST', $uri, $data, $headers)->withCookies($this->cookies));
    }

    /** @param array<string, mixed> $payload */
    protected function postJson(string $uri, array $payload = [], array $headers = []): Response
    {
        $headers += ['X-CSRF-Token' => $this->session()->token(), 'Accept' => 'application/json'];

        return $this->app->handle(Request::create('POST', $uri, [], $headers, (string) json_encode($payload))->withCookies($this->cookies));
    }

    protected function assertRedirectsTo(string $path, Response $response): void
    {
        $this->assertContains($response->status(), [301, 302, 303], 'Expected a redirect, got ' . $response->status());
        $this->assertSame('http://pos.test' . $path, $response->header('Location'));
    }
}
