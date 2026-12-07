<?php

namespace Maya719\AppAds\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Models\Entry;
use Maya719\AppAds\Models\Revision;
use Maya719\AppAds\Tests\TestCase;

class CommandsTest extends TestCase
{
    private const FILE = "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\nunity3d.com, 123, DIRECT, 96cabb5fbdde37a7\n";

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'app-ads-test-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: []);
        @rmdir($this->dir);
        @unlink(public_path('app-ads.txt'));
        parent::tearDown();
    }

    private function file(string $content): string
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.'app-ads.txt';
        file_put_contents($path, $content);

        return $path;
    }

    public function test_import_from_file(): void
    {
        $this->artisan('app-ads:import', ['path' => $this->file(self::FILE)])
            ->expectsOutputToContain('2 added')
            ->assertExitCode(0);

        $this->assertSame(2, Entry::count());
        $this->assertSame('import', Revision::first()->source);
    }

    public function test_import_merges_real_world_duplicates(): void
    {
        // Pairs taken from a production app-ads.txt that the first version refused.
        $file = "Pubnative.net, 1008770, RESELLER, d641df8625486a7b \n"
            ."openx.com,540679900,RESELLER\n"
            ."themediagrid.com, NC7LXT, RESELLER, 9fac4a4a87c2a44f\n"
            ."pubnative.net, 1008770, RESELLER, d641df8625486a7b\n"
            ."openx.com, 540679900, RESELLER, 6a698e2ec38604c6\n"
            ."themediagrid.com, NC7LXT, RESELLER, 35d5010d7789b49d\n";

        $this->artisan('app-ads:import', ['path' => $this->file($file)])
            ->expectsOutputToContain('3 added')
            ->expectsOutputToContain('Duplicate of line 1')
            ->assertExitCode(0);

        $this->assertSame(
            "pubnative.net, 1008770, RESELLER, d641df8625486a7b\n"
            ."openx.com, 540679900, RESELLER, 6a698e2ec38604c6\n"
            ."themediagrid.com, NC7LXT, RESELLER, 9fac4a4a87c2a44f\n",
            $this->app->make(AppAdsManager::class)->currentContent()
        );
    }

    public function test_import_limits_warning_output(): void
    {
        $file = '';
        for ($i = 1; $i <= 30; $i++) {
            $file .= sprintf("google.com, pub-%016d, RESELLER\n", $i); // each one: missing cert warning
        }

        $this->artisan('app-ads:import', ['path' => $this->file($file)])
            ->expectsOutputToContain('30 added')
            ->expectsOutputToContain('...and 10 more warnings')
            ->assertExitCode(0);
    }

    public function test_import_missing_file_fails(): void
    {
        $this->artisan('app-ads:import', ['path' => $this->dir.DIRECTORY_SEPARATOR.'nope.txt'])
            ->assertExitCode(1);
    }

    public function test_import_asks_before_replacing(): void
    {
        $this->app->make(AppAdsManager::class)->save("unity3d.com, 9, DIRECT, 96cabb5fbdde37a7\n");

        $this->artisan('app-ads:import', ['path' => $this->file(self::FILE)])
            ->expectsConfirmation('This replaces the current app-ads.txt. Continue?', 'no')
            ->assertExitCode(1);

        $this->assertSame(1, Entry::count());
    }

    public function test_import_reports_errors(): void
    {
        $this->artisan('app-ads:import', ['path' => $this->file("google.com, pub-1234567890123456, DIRECT\nbad line\n")])
            ->expectsOutputToContain('line 2')
            ->assertExitCode(1);

        $this->assertSame(0, Entry::count());
    }

    public function test_import_dry_run_writes_nothing(): void
    {
        $this->artisan('app-ads:import', ['path' => $this->file(self::FILE), '--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame(0, Entry::count());
    }

    public function test_import_from_public_offers_rename(): void
    {
        file_put_contents(public_path('app-ads.txt'), self::FILE);

        $this->artisan('app-ads:import')
            ->expectsConfirmation('Rename it to app-ads.txt.bak?', 'yes')
            ->assertExitCode(0);

        $this->assertFileDoesNotExist(public_path('app-ads.txt'));
        $this->assertFileExists(public_path('app-ads.txt.bak'));
        @unlink(public_path('app-ads.txt.bak'));
    }

    public function test_export_writes_file(): void
    {
        $this->app->make(AppAdsManager::class)->save(self::FILE);
        Cache::flush();
        $path = $this->dir.DIRECTORY_SEPARATOR.'out.txt';

        $this->artisan('app-ads:export', ['path' => $path])->assertExitCode(0);

        $this->assertSame(self::FILE, file_get_contents($path));
        $this->assertSame(self::FILE, Cache::get('app-ads.txt'));
    }

    public function test_check_passes_when_clean(): void
    {
        $this->app->make(AppAdsManager::class)->save(self::FILE);
        // A store that survives a database outage (only the driver name is checked).
        config(['cache.stores.shared' => ['driver' => 'redis'], 'app-ads.cache.store' => 'shared']);

        $this->artisan('app-ads:check')->assertExitCode(0);
    }

    public function test_check_warns_on_static_file_and_missing_token(): void
    {
        config(['app-ads.api.token' => null]);
        file_put_contents(public_path('app-ads.txt'), self::FILE);

        $this->artisan('app-ads:check')
            ->expectsOutputToContain('public/app-ads.txt')
            ->expectsOutputToContain('APP_ADS_API_TOKEN')
            ->assertExitCode(1);
    }

    public function test_check_lists_entry_warnings(): void
    {
        $this->app->make(AppAdsManager::class)->save("aplovin.com, abc, DIRECT\n");

        $this->artisan('app-ads:check')
            ->expectsOutputToContain('applovin.com')
            ->assertExitCode(1);
    }

    public function test_prune_without_keep_does_nothing(): void
    {
        $this->app->make(AppAdsManager::class)->save(self::FILE);

        $this->artisan('app-ads:prune-revisions')
            ->expectsOutputToContain('nothing pruned')
            ->assertExitCode(0);

        $this->assertSame(1, Revision::count());
    }

    public function test_prune_keeps_newest(): void
    {
        $manager = $this->app->make(AppAdsManager::class);
        $ids = [];
        foreach (['1', '2', '3', '4'] as $n) {
            $ids[] = $manager->save("unity3d.com, {$n}, DIRECT, 96cabb5fbdde37a7\n")->revisionId;
        }
        config(['app-ads.revisions.keep' => 2]);

        $this->artisan('app-ads:prune-revisions')->assertExitCode(0);

        $this->assertSame([$ids[3], $ids[2]], Revision::orderByDesc('id')->pluck('id')->all());
    }
}
