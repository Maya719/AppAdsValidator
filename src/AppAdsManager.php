<?php

namespace Maya719\AppAds;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Maya719\AppAds\Exceptions\ContentUnavailable;
use Maya719\AppAds\Exceptions\EmptyFileRefused;
use Maya719\AppAds\Exceptions\RevisionConflict;
use Maya719\AppAds\Exceptions\SaveInProgress;
use Maya719\AppAds\Models\Revision;
use Throwable;

/**
 * Saves and serves app-ads.txt. The file is stored exactly as given: every save
 * becomes a revision, and the newest revision is what /app-ads.txt serves.
 */
class AppAdsManager
{
    public function __construct(
        private readonly Cache $cache,
        private readonly string $cacheKey,
        private readonly int $lockWaitSeconds = 10,
    ) {
    }

    /**
     * Store the whole file as-is. No validation, no normalization.
     * Saves are serialized with a cache lock so overlapping requests can't interleave.
     *
     * @throws EmptyFileRefused|RevisionConflict|SaveInProgress
     */
    public function save(
        string $content,
        bool $allowEmpty = false,
        ?int $baseRevisionId = null,
        string $source = 'api',
        ?int $restoredFromId = null,
    ): SaveResult {
        $entries = self::countEntries($content);

        // Guard against an accidentally cleared textarea wiping the published file.
        if ($entries === 0 && ! $allowEmpty) {
            throw new EmptyFileRefused();
        }

        return $this->locked(function () use ($content, $entries, $baseRevisionId, $source, $restoredFromId) {
            if ($baseRevisionId !== null) {
                $latestId = $this->latestRevision()?->id;
                if ($latestId !== $baseRevisionId) {
                    throw new RevisionConflict($latestId);
                }
            }

            $revision = Revision::create([
                'content' => $content,
                'source' => $source,
                'restored_from_id' => $restoredFromId,
                'entries_count' => $entries,
            ]);

            $this->refreshCacheSafely();

            return new SaveResult($revision->id, $content, $entries);
        });
    }

    /**
     * Lines that are not blank and not comments.
     */
    public static function countEntries(string $content): int
    {
        $count = 0;
        foreach (preg_split('/\r\n|\n|\r/', $content) as $line) {
            $line = trim($line);
            if ($line !== '' && ! str_starts_with($line, '#')) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * The file as last saved ('' when nothing is saved).
     */
    public function currentContent(): string
    {
        return (string) Revision::query()->orderByDesc('id')->value('content');
    }

    /**
     * The text to serve at /app-ads.txt. '' means there is no file.
     *
     * @throws ContentUnavailable when the database fails and nothing is cached
     */
    public function served(): string
    {
        try {
            $cached = $this->cache->get($this->cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        } catch (Throwable) {
            // Cache store down: fall through to the database.
        }

        try {
            $content = $this->currentContent();
        } catch (Throwable $e) {
            throw new ContentUnavailable('app-ads.txt could not be loaded', previous: $e);
        }

        // Never cache "no file": a later DB restore must show up without cache:clear.
        if ($content !== '') {
            try {
                $this->cache->forever($this->cacheKey, $content);
            } catch (Throwable) {
                // Serving matters more than caching.
            }
        }

        return $content;
    }

    public function refreshCache(): void
    {
        $content = $this->currentContent();

        if ($content === '') {
            $this->cache->forget($this->cacheKey);
        } else {
            $this->cache->forever($this->cacheKey, $content);
        }
    }

    public function latestRevision(): ?Revision
    {
        return Revision::query()->orderByDesc('id')->first();
    }

    /**
     * After a save the cache must never keep the previous file: if writing the
     * new one fails, drop the key so served() reloads from the database.
     */
    private function refreshCacheSafely(): void
    {
        try {
            $this->refreshCache();
        } catch (Throwable $e) {
            report($e);
            try {
                $this->cache->forget($this->cacheKey);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(callable $callback): mixed
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        try {
            return $store->lock($this->cacheKey.':save', 60)->block($this->lockWaitSeconds, $callback);
        } catch (LockTimeoutException) {
            throw new SaveInProgress();
        }
    }
}
