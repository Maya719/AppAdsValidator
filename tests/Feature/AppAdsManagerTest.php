<?php

namespace Maya719\AppAds\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Exceptions\ContentUnavailable;
use Maya719\AppAds\Exceptions\EmptyFileRefused;
use Maya719\AppAds\Exceptions\RevisionConflict;
use Maya719\AppAds\Models\Revision;
use Maya719\AppAds\Tests\TestCase;

class AppAdsManagerTest extends TestCase
{
    private const FILE = "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\napplovin.com, abc123, DIRECT\n";

    private function manager(): AppAdsManager
    {
        return $this->app->make(AppAdsManager::class);
    }

    public function test_save_creates_revision_and_cache(): void
    {
        $result = $this->manager()->save(self::FILE);

        $this->assertSame(1, Revision::count());
        $revision = Revision::first();
        $this->assertSame($result->revisionId, $revision->id);
        $this->assertSame('api', $revision->source);
        $this->assertSame(2, $revision->entries_count);
        $this->assertSame(self::FILE, $revision->content);
        $this->assertSame(self::FILE, $result->content);
        $this->assertSame(self::FILE, $this->manager()->currentContent());
        $this->assertSame(self::FILE, Cache::get('app-ads.txt'));
    }

    public function test_content_is_saved_exactly_as_sent(): void
    {
        // Mixed case, odd spacing, CRLF, duplicates, an invalid line, a
        // provider-rule violation and comments: nothing is changed or refused.
        $raw = "# Header\r\n"
            ."Pubnative.net, 1008770, RESELLER, d641df8625486a7b \r\n"
            ."pubnative.net, 1008770, RESELLER, d641df8625486a7b\r\n"
            ."openx.com,540679900,RESELLER\r\n"
            ."google.com, 12345, DIRECT, wrongcert\r\n"
            ."this line is not valid app-ads.txt\r\n"
            ."\r\n"
            ."CONTACT=https://example.com/#ads\r\n";

        $result = $this->manager()->save($raw);

        $this->assertSame($raw, $result->content);
        $this->assertSame($raw, Revision::first()->content);
        $this->assertSame($raw, $this->manager()->served());
        $this->assertSame(6, $result->entriesCount);
    }

    public function test_to_array_shape(): void
    {
        $array = $this->manager()->save(self::FILE)->toArray();

        $this->assertSame(['revision_id', 'content', 'entries_count'], array_keys($array));
    }

    public function test_empty_save_refused(): void
    {
        $this->expectException(EmptyFileRefused::class);

        $this->manager()->save("# only comment\n\n   \n");
    }

    public function test_empty_save_allowed_with_flag(): void
    {
        $this->manager()->save(self::FILE);
        $this->manager()->save('', allowEmpty: true);

        $this->assertSame('', $this->manager()->currentContent());
        $this->assertSame(2, Revision::count());
        $this->assertSame('', $this->manager()->served());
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

    public function test_restore_source_is_recorded(): void
    {
        $first = $this->manager()->save(self::FILE);
        $this->manager()->save(self::FILE, source: 'restore', restoredFromId: $first->revisionId);

        $latest = $this->manager()->latestRevision();
        $this->assertSame('restore', $latest->source);
        $this->assertSame($first->revisionId, $latest->restored_from_id);
    }

    public function test_serves_from_db_after_cache_flush(): void
    {
        $this->manager()->save(self::FILE);
        Cache::flush();

        $this->assertSame(self::FILE, $this->manager()->served());
        $this->assertSame(self::FILE, Cache::get('app-ads.txt'));
    }

    public function test_served_is_empty_string_when_nothing_saved(): void
    {
        $this->assertSame('', $this->manager()->served());
    }

    public function test_served_falls_back_to_cache_when_db_fails(): void
    {
        $this->manager()->save(self::FILE);
        Schema::drop('app_ads_revisions');

        $this->assertSame(self::FILE, $this->manager()->served());
    }

    public function test_served_throws_when_db_fails_and_no_cache(): void
    {
        Schema::drop('app_ads_revisions');

        $this->expectException(ContentUnavailable::class);

        $this->manager()->served();
    }
}
