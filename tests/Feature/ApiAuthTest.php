<?php

namespace Maya719\AppAds\Tests\Feature;

use Maya719\AppAds\Http\Middleware\AuthenticateToken;
use Maya719\AppAds\Tests\TestCase;

class ApiAuthTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('/_probe', fn () => 'ok')->middleware(AuthenticateToken::class);
    }

    public function test_missing_token_401(): void
    {
        $this->getJson('/_probe')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_wrong_token_401(): void
    {
        $this->withToken('nope')->getJson('/_probe')->assertUnauthorized();
    }

    public function test_unset_config_token_always_401(): void
    {
        config(['app-ads.api.token' => null]);

        $this->withToken('')->getJson('/_probe')->assertUnauthorized();
        $this->withToken('x')->getJson('/_probe')->assertUnauthorized();
        $this->getJson('/_probe')->assertUnauthorized();
    }

    public function test_correct_token_passes(): void
    {
        $this->withToken('test-token')->get('/_probe')->assertOk()->assertSee('ok');
    }
}
