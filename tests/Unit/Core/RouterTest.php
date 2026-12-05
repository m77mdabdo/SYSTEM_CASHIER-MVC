<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\Request;
use App\Core\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->get('/orders', [self::class, 'index'], 'orders.index');
        $this->router->get('/orders/{id}', [self::class, 'show'], 'orders.show');
        $this->router->post('/orders/{id}/cancel', [self::class, 'cancel']);
        $this->router->group(['prefix' => 'admin', 'middleware' => ['auth']], function (Router $r): void {
            $r->group(['middleware' => ['can:users.manage']], function (Router $r): void {
                $r->get('/users/{slug}', [self::class, 'user'], 'admin.users.show');
            });
        });
    }

    public function test_it_matches_static_and_parameterised_routes(): void
    {
        [$route, $params] = $this->router->match(Request::create('GET', '/orders/42'));

        $this->assertSame([self::class, 'show'], $route->action);
        $this->assertSame(['id' => '42'], $params);
    }

    public function test_id_parameters_only_accept_digits(): void
    {
        $this->expectException(NotFoundException::class);
        $this->router->match(Request::create('GET', '/orders/abc'));
    }

    public function test_wrong_method_is_405_with_allow_header(): void
    {
        try {
            $this->router->match(Request::create('DELETE', '/orders/1/cancel'));
            $this->fail('Expected 405');
        } catch (HttpException $e) {
            $this->assertSame(405, $e->statusCode());
            $this->assertSame('POST', $e->headers()['Allow']);
        }
    }

    public function test_groups_stack_prefix_and_middleware(): void
    {
        [$route, $params] = $this->router->match(Request::create('GET', '/admin/users/sara'));

        $this->assertSame(['auth', 'can:users.manage'], $route->middleware);
        $this->assertSame(['slug' => 'sara'], $params);
    }

    public function test_it_generates_urls_from_names(): void
    {
        $this->assertSame('/orders/7', $this->router->url('orders.show', ['id' => 7]));
        $this->assertSame('/admin/users/a%20b', $this->router->url('admin.users.show', ['slug' => 'a b']));
    }

    public function test_head_requests_match_get_routes(): void
    {
        [$route] = $this->router->match(Request::create('HEAD', '/orders'));

        $this->assertSame('orders.index', $route->name);
    }
}
