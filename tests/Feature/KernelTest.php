<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Http\JsonResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\Router;
use App\Core\Validation\Validator;
use Tests\TestCase;

final class KernelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $router = $this->make(Router::class);
        $router->get('/_test/ok', [EchoController::class, 'ok']);
        $router->post('/_test/save', [EchoController::class, 'save']);
        $router->get('/_test/item/{id}', [EchoController::class, 'item']);
    }

    public function test_unknown_routes_render_a_404_page(): void
    {
        $response = $this->get('/does-not-exist');

        $this->assertSame(404, $response->status());
        $this->assertStringContainsString('404', $response->content());
    }

    public function test_api_clients_get_json_errors(): void
    {
        $response = $this->get('/does-not-exist', [], ['Accept' => 'application/json']);

        $this->assertSame(404, $response->status());
        $this->assertSame('application/json; charset=UTF-8', $response->header('Content-Type'));
    }

    public function test_every_response_carries_security_headers(): void
    {
        $response = $this->get('/_test/ok');

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString("script-src 'self'", (string) $response->header('Content-Security-Policy'));
        $this->assertSame('DENY', $response->header('X-Frame-Options'));
        $this->assertSame('nosniff', $response->header('X-Content-Type-Options'));
        $this->assertSame('no-store, private', $response->header('Cache-Control'));
    }

    public function test_post_without_csrf_token_is_rejected_with_419(): void
    {
        $response = $this->app->handle(Request::create('POST', '/_test/save', ['name' => 'x']));

        $this->assertSame(419, $response->status());
    }

    public function test_post_with_wrong_csrf_header_is_rejected(): void
    {
        $response = $this->app->handle(Request::create('POST', '/_test/save', [], ['X-CSRF-Token' => 'forged', 'Accept' => 'application/json'], '{"name":"x"}'));

        $this->assertSame(419, $response->status());
    }

    public function test_valid_post_reaches_the_controller(): void
    {
        $response = $this->postJson('/_test/save', ['name' => 'Kabsa']);

        $this->assertSame(200, $response->status());
        $this->assertSame(['name' => 'Kabsa'], json_decode($response->content(), true));
    }

    public function test_invalid_json_input_returns_422_with_field_errors(): void
    {
        $response = $this->postJson('/_test/save', ['name' => '']);

        $this->assertSame(422, $response->status());
        $this->assertArrayHasKey('name', json_decode($response->content(), true)['errors']);
    }

    public function test_invalid_form_redirects_back_with_errors_and_old_input(): void
    {
        $response = $this->post('/_test/save', ['name' => '', 'password' => 'secret'], ['Referer' => 'http://pos.test/_test/form']);

        $this->assertRedirectsTo('/_test/form', $response);
        $this->assertNotNull(error('name'));
        $this->assertNull(old('password'), 'Passwords must never be flashed back.');
    }

    public function test_foreign_referer_is_never_used_for_redirects(): void
    {
        $response = $this->post('/_test/save', ['name' => ''], ['Referer' => 'https://evil.example/phish']);

        $this->assertRedirectsTo('/_test/save', $response);
    }

    public function test_route_parameters_are_cast_to_declared_types(): void
    {
        $this->assertSame('{"id":15}', $this->get('/_test/item/15')->content());
    }

    public function test_health_endpoint_reports_database_status(): void
    {
        $this->assertSame('{"status":"ok"}', $this->get('/health')->content());
    }
}

final class EchoController
{
    public function __construct(private Validator $validator)
    {
    }

    public function ok(): Response
    {
        return new Response('ok');
    }

    public function save(Request $request): JsonResponse
    {
        return new JsonResponse($this->validator->validate($request->all(), ['name' => 'required|string']));
    }

    public function item(int $id): JsonResponse
    {
        return new JsonResponse(['id' => $id]);
    }
}
