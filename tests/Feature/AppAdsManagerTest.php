<?php

namespace Maya719\AppAds\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Exceptions\ContentUnavailable;
use Maya719\AppAds\Exceptions\EmptyFileRefused;
use Maya719\AppAds\Exceptions\RevisionConflict;
use Maya719\AppAds\Exceptions\ValidationFailed;
use Maya719\AppAds\Models\Entry;
use Maya719\AppAds\Models\Revision;
use Maya719\AppAds\Tests\TestCase;

class AppAdsManagerTest extends TestCase
{
    private const FILE = "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\napplovin.com, abc123, DIRECT\n";

    private function manager(): AppAdsManager
    {
        return $this->app->make(AppAdsManager::class);
    }

    public function test_save_creates_entries_revision_and_cache(): void
    {
        $result = $this->manager()->save(self::FILE);

        $this->assertSame(1, Revision::count());
        $revision = Revision::first();
        $this->assertSame($result->revisionId, $revision->id);
        $this->assertSame('api', $revision->source);
        $this->assertSame(2, $revision->entries_count);
        $this->assertSame($this->manager()->currentContent(), $revision->content);
        $this->assertSame(self::FILE, $result->content);
        $this->assertSame(self::FILE, Cache::get('app-ads.txt'));
        $this->assertSame(2, $result->summary->added);
    }

    public function test_save_stores_warnings_on_revision(): void
    {
        $result = $this->manager()->save("goggle.com, pub-1234567890123456, DIRECT\n");

        $warnings = Revision::first()->warnings;
        $this->assertSame('possible_typo', $warnings[0]['code'] ?? null);
        $this->assertSame('possible_typo', $result->warnings[0]->code);
    }

    public function test_invalid_save_changes_nothing(): void
    {
        $this->manager()->save(self::FILE);

        try {
            $this->manager()->save("google.com, pub-1, OWNER\n");
            $this->fail('Expected ValidationFailed');
        } catch (ValidationFailed $e) {
            $this->assertSame('format', $e->result->errors[0]->code);
        }

        $this->assertSame(2, Entry::count());
        $this->assertSame(1, Revision::count());
    }

    public function test_empty_save_refused(): void
    {
        $this->expectException(EmptyFileRefused::class);

        $this->manager()->save("# only comment\n");
    }

    public function test_empty_save_allowed_with_flag(): void
    {
        $this->manager()->save(self::FILE);
        $this->manager()->save('', allowEmpty: true);

        $this->assertSame(0, Entry::count());
        $this->assertSame(2, Entry::onlyTrashed()->count());
        $this->assertSame(2, Revision::count());
    }

    public function test_conflict_on_stale_base_revision(): void
    {
        $first = $this->manager()->save(self::FILE);
        $second = $this->manager()->save("unity.com, 1, DIRECT\n");

        try {
            $this->manager()->save(self::FILE, baseRevisionId: $first->revisionId);
            $this->fail('Expected RevisionConflict');
        } catch (RevisionConflict $e) {
            $this->assertSame($second->revisionId, $e->latestRevisionId);
        }
    }

    public function test_matching_base_revision_saves(): void
    {
        $first = $this->manager()->save(self::FILE);

        $result = $this->manager()->save("unity.com, 1, DIRECT\n", baseRevisionId: $first->revisionId);

        $this->assertNotNull($result->revisionId);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $result = $this->manager()->save(self::FILE, dryRun: true);

        $this->assertTrue($result->dryRun);
        $this->assertNull($result->revisionId);
        $this->assertSame(2, $result->summary->added);
        $this->assertSame(0, Entry::withTrashed()->count());
        $this->assertSame(0, Revision::count());
        $this->assertNull(Cache::get('app-ads.txt'));
    }

    public function test_restore_source_is_recorded(): void
    {
        $first = $this->manager()->save(self::FILE);
        $this->manager()->save(self::FILE, source: 'restore', restoredFromId: $first->revisionId);

        $latest = $this->manager()->latestRevision();
        $this->assertSame('restore', $latest->source);
        $this->assertSame($first->revisionId, $latest->restored_from_id);
    }

    public function test_to_array_shape(): void
    {
        $array = $this->manager()->save(self::FILE)->toArray();

        $this->assertSame(
            ['revision_id', 'content', 'added', 'removed', 'restored', 'unchanged', 'warnings', 'dry_run'],
            array_keys($array)
        );
    }

    public function test_serves_from_db_after_cache_flush(): void
    {
        $this->manager()->save(self::FILE);
        Cache::flush();

        $this->assertSame(self::FILE, $this->manager()->served());
        $this->assertSame(self::FILE, Cache::get('app-ads.txt'));
    }

    public function test_served_is_empty_string_when_no_entries(): void
    {
        $this->assertSame('', $this->manager()->served());
    }

    public function test_served_falls_back_to_cache_when_db_fails(): void
    {
        $this->manager()->save(self::FILE);
        Schema::drop('app_ads_entries');

        $this->assertSame(self::FILE, $this->manager()->served());
    }

    public function test_served_throws_when_db_fails_and_no_cache(): void
    {
        Schema::drop('app_ads_entries');

        $this->expectException(ContentUnavailable::class);

        $this->manager()->served();
    }
}
