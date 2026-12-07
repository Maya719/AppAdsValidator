<?php

namespace Maya719\AppAds\Tests\Feature;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Exceptions\EmptyFileRefused;
use Maya719\AppAds\Exceptions\SaveInProgress;
use Maya719\AppAds\Parsing\Parser;
use Maya719\AppAds\Rendering\Renderer;
use Maya719\AppAds\Sync\EntrySynchronizer;
use Maya719\AppAds\Tests\TestCase;
use Maya719\AppAds\Validation\Validator;
use RuntimeException;

class ReviewFixesTest extends TestCase
{
    private const OLD = "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n";

    private const NEW = "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\nunity3d.com, 1, DIRECT, 96cabb5fbdde37a7\n";

    private function managerWith(Repository $cache, int $lockWait = 10): AppAdsManager
    {
        return new AppAdsManager(
            $this->app->make(Validator::class),
            new EntrySynchronizer(),
            new Renderer(),
            $cache,
            'app-ads.txt',
            $lockWait,
        );
    }

    // Finding 1: cache write failure after commit must not keep the old file published.
    public function test_failed_cache_refresh_does_not_leave_stale_file(): void
    {
        $store = new class extends ArrayStore
        {
            public bool $failWrites = false;

            public function forever($key, $value)
            {
                if ($this->failWrites) {
                    throw new RuntimeException('cache write failed');
                }

                return parent::forever($key, $value);
            }
        };
        $manager = $this->managerWith(new Repository($store));
        $manager->save(self::OLD);
        $this->assertSame(self::OLD, $manager->served());

        $store->failWrites = true;
        $manager->save(self::NEW); // must not throw: the save is committed

        $this->assertSame(self::NEW, $manager->served());
    }

    // Finding 2: concurrent saves are serialized with a lock.
    public function test_save_waits_for_lock_and_reports_busy(): void
    {
        $cache = new Repository(new ArrayStore());
        $manager = $this->managerWith($cache, lockWait: 0);
        $cache->lock('app-ads.txt:save', 30)->acquire();

        $this->expectException(SaveInProgress::class);

        $manager->save(self::OLD);
    }

    public function test_busy_save_returns_409_json(): void
    {
        $this->app->instance(AppAdsManager::class, $this->managerWith(
            $cache = new Repository(new ArrayStore()),
            lockWait: 0,
        ));
        $cache->lock('app-ads.txt:save', 30)->acquire();

        $this->withToken('test-token')->putJson('/api/app-ads/file', ['content' => self::OLD])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Another save is in progress. Try again.');
    }

    // Finding 3: API answers JSON even without "Accept: application/json".
    public function test_api_returns_json_errors_without_accept_header(): void
    {
        $server = ['HTTP_AUTHORIZATION' => 'Bearer test-token', 'HTTP_ACCEPT' => '*/*', 'CONTENT_TYPE' => 'application/json'];

        $this->call('PUT', '/api/app-ads/file', [], [], [], $server, json_encode(['force' => 'yes']))
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json');

        $this->call('GET', '/api/app-ads/revisions/999', [], [], [], $server)
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/json');
    }

    // Finding 4: invisible Unicode in IDs.
    public function test_nbsp_around_fields_is_cleaned(): void
    {
        $result = (new Parser())->parse("applovin.com,\u{00A0}abc123\u{00A0}, DIRECT");

        $this->assertSame([], $result->errors);
        $this->assertSame('abc123', $result->lines[0]->publisherId);
    }

    public function test_zero_width_space_inside_id_is_error(): void
    {
        $result = (new Parser())->parse("applovin.com, abc\u{200B}123, DIRECT");

        $this->assertSame('format', $result->errors[0]->code);
    }

    public function test_non_ascii_in_ids_is_error(): void
    {
        $parser = new Parser();

        $this->assertSame('format', $parser->parse('applovin.com, abcé, DIRECT')->errors[0]->code);
        $this->assertSame('format', $parser->parse('google.com, pub-1, DIRECT, f08c47fec0942fa0é')->errors[0]->code);
    }

    // Finding 5: a file with only variables would wipe every seller.
    public function test_variables_only_file_is_refused(): void
    {
        $manager = $this->app->make(AppAdsManager::class);
        $manager->save(self::OLD);

        $this->expectException(EmptyFileRefused::class);

        $manager->save("CONTACT=me@example.com\n");
    }

    // Finding 6: warn when the cache store dies with the database.
    public function test_check_warns_on_database_cache_store(): void
    {
        $this->app->make(AppAdsManager::class)->save(self::OLD);
        config(['cache.stores.db' => ['driver' => 'database'], 'app-ads.cache.store' => 'db']);

        $this->artisan('app-ads:check')
            ->expectsOutputToContain('APP_ADS_CACHE_STORE')
            ->assertExitCode(1);
    }

    // Finding 9: an empty result must not be cached forever.
    public function test_empty_result_is_not_cached(): void
    {
        $manager = $this->app->make(AppAdsManager::class);
        $this->assertSame('', $manager->served());

        // e.g. the database is restored from a backup outside the package
        (new EntrySynchronizer())->sync((new Parser())->parse(self::OLD)->lines);

        $this->assertSame(self::OLD, $manager->served());
    }
}
