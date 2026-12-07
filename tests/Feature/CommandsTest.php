<?php

namespace Maya719\AppAds\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Maya719\AppAds\AppAdsManager;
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

    private function current(): string
    {
        return $this->app->make(AppAdsManager::class)->currentContent();
    }

    public function test_import_from_file(): void
    {
        $this->artisan('app-ads:import', ['path' => $this->file(self::FILE)])
            ->expectsOutputToContain('Imported 2 entries')
            ->assertExitCode(0);

        $this->assertSame(self::FILE, $this->current());
        $this->assertSame('import', Revision::first()->source);
    }

    public function test_import_keeps_file_exactly_as_is(): void
    {
        // Pairs from a production app-ads.txt, plus lines that aren't valid at all.
        $file = "Pubnative.net, 1008770, RESELLER, d641df8625486a7b \r\n"
            ."openx.com,540679900,RESELLER\r\n"
            ."pubnative.net, 1008770, RESELLER, d641df8625486a7b\r\n"
            ."themediagrid.com, NC7LXT, RESELLER, 35d5010d7789b49d\r\n"
            ."google.com, pub-1, OWNER\r\n"
            ."not a line\r\n";

        $this->artisan('app-ads:import', ['path' => $this->file($file)])
            ->expectsOutputToContain('Imported 6 entries')
            ->assertExitCode(0);

        $this->assertSame($file, $this->current());
    }

    public function test_import_missing_file_fails(): void
    {
        $this->artisan('app-ads:import', ['path' => $this->dir.DIRECTORY_SEPARATOR.'nope.txt'])
            ->assertExitCode(1);
    }

    public function test_import_empty_file_fails(): void
    {
        $this->artisan('app-ads:import', ['path' => $this->file("\n# nothing\n")])
            ->assertExitCode(1);

        $this->assertSame(0, Revision::count());
    }

    public function test_import_asks_before_replacing(): void
    {
        $this->app->make(AppAdsManager::class)->save("unity3d.com, 9, DIRECT, 96cabb5fbdde37a7\n");

        $this->artisan('app-ads:import', ['path' => $this->file(self::FILE)])
            ->expectsConfirmation('This replaces the current app-ads.txt. Continue?', 'no')
            ->assertExitCode(1);

        $this->assertSame("unity3d.com, 9, DIRECT, 96cabb5fbdde37a7\n", $this->current());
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
    }

    public function test_check_passes_when_clean(): void
    {
        $this->app->make(AppAdsManager::class)->save("this line is not valid but check doesn't validate\n");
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
