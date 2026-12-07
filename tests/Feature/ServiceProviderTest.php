<?php

namespace Maya719\AppAds\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Maya719\AppAds\Tests\TestCase;

class ServiceProviderTest extends TestCase
{
    public function test_config_is_merged(): void
    {
        $this->assertSame('app-ads.txt', config('app-ads.route.path'));
        $this->assertSame('api/app-ads', config('app-ads.api.prefix'));
        $this->assertSame('test-token', config('app-ads.api.token'));
    }

    public function test_migrations_create_only_the_revisions_table(): void
    {
        $this->assertTrue(Schema::hasTable('app_ads_revisions'));
        $this->assertFalse(Schema::hasTable('app_ads_entries'));
        $this->assertNull(config('app-ads.tables.entries'));
    }

    public function test_upgrade_migration_drops_the_old_entries_table(): void
    {
        Schema::create('app_ads_entries', function (Blueprint $table) {
            $table->id();
        });

        $migration = require __DIR__.'/../../database/migrations/2026_12_07_000001_drop_app_ads_entries_table.php';
        $migration->up();

        $this->assertFalse(Schema::hasTable('app_ads_entries'));
        $this->assertTrue(Schema::hasTable('app_ads_revisions'));
    }
}
