<?php

namespace Maya719\AppAds\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Tests\TestCase;

class PublicRouteTest extends TestCase
{
    private const FILE = "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n";

    public function test_serves_saved_file(): void
    {
        $this->app->make(AppAdsManager::class)->save(self::FILE);

        $response = $this->get('/app-ads.txt');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertSame(self::FILE, $response->getContent());
    }

    public function test_404_when_no_entries(): void
    {
        $this->get('/app-ads.txt')->assertNotFound();
    }

    public function test_503_when_db_down_and_no_cache(): void
    {
        Schema::drop('app_ads_revisions');
        Cache::flush();

        $this->get('/app-ads.txt')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '60');
    }

    public function test_no_token_needed_and_no_cookies(): void
    {
        $this->app->make(AppAdsManager::class)->save(self::FILE);

        $response = $this->get('/app-ads.txt');

        $response->assertOk();
        $this->assertEmpty($response->headers->getCookies());
    }
}
