<?php

namespace Maya719\AppAds\Tests\Feature;

use Maya719\AppAds\Tests\TestCase;

class ServiceProviderTest extends TestCase
{
    public function test_config_is_merged(): void
    {
        $this->assertSame('app-ads.txt', config('app-ads.route.path'));
        $this->assertSame('api/app-ads', config('app-ads.api.prefix'));
        $this->assertSame('test-token', config('app-ads.api.token'));
    }
}
