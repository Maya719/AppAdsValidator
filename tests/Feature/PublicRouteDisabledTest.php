<?php

namespace Maya719\AppAds\Tests\Feature;

use Maya719\AppAds\Tests\TestCase;

class PublicRouteDisabledTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('app-ads.route.enabled', false);
        $app['config']->set('app-ads.route.path', 'custom/app-ads.txt');
    }

    public function test_route_disabled_by_config(): void
    {
        $this->get('/app-ads.txt')->assertNotFound();
        $this->get('/custom/app-ads.txt')->assertNotFound();
    }
}
