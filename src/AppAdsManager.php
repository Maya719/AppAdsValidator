<?php

namespace Maya719\AppAds;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;
use Maya719\AppAds\Exceptions\ContentUnavailable;
use Maya719\AppAds\Exceptions\EmptyFileRefused;
use Maya719\AppAds\Exceptions\RevisionConflict;
use Maya719\AppAds\Exceptions\ValidationFailed;
use Maya719\AppAds\Models\Entry;
use Maya719\AppAds\Models\Revision;
use Maya719\AppAds\Parsing\Issue;
use Maya719\AppAds\Rendering\Renderer;
use Maya719\AppAds\Sync\EntrySynchronizer;
use Maya719\AppAds\Validation\Validator;
use Throwable;

/**
 * Entry point for saving and serving app-ads.txt.
 */
class AppAdsManager
{
    public function __construct(
        private readonly Validator $validator,
        private readonly EntrySynchronizer $synchronizer,
        private readonly Renderer $renderer,
        private readonly Cache $cache,
        private readonly string $cacheKey,
    ) {
    }

    /**
     * Replace the whole file. Either everything is applied or nothing changes.
     *
     * @throws ValidationFailed|EmptyFileRefused|RevisionConflict
     */
    public function save(
        string $content,
        bool $force = false,
        bool $dryRun = false,
        bool $allowEmpty = false,
        ?int $baseRevisionId = null,
        string $source = 'api',
        ?int $restoredFromId = null,
    ): SaveResult {
        $result = $this->validator->validate($content, $force);

        if (! $result->isValid()) {
            throw new ValidationFailed($result);
        }

        if ($result->entriesCount() === 0 && ! $allowEmpty) {
            throw new EmptyFileRefused();
        }

        if ($baseRevisionId !== null) {
            $latestId = $this->latestRevision()?->id;
            if ($latestId !== $baseRevisionId) {
                throw new RevisionConflict($latestId);
            }
        }

        $rendered = $this->renderer->render($result->lines);
        $db = $this->connection();

        if ($dryRun) {
            $db->beginTransaction();
            try {
                $summary = $this->synchronizer->sync($result->lines);
            } finally {
                $db->rollBack();
            }

            return new SaveResult(null, $rendered, $summary, $result->warnings, true);
        }

        [$summary, $revision] = $db->transaction(function () use ($result, $rendered, $source, $restoredFromId) {
            $summary = $this->synchronizer->sync($result->lines);

            $revision = Revision::create([
                'content' => $rendered,
                'source' => $source,
                'restored_from_id' => $restoredFromId,
                'entries_count' => $result->entriesCount(),
                'warnings' => $result->warnings === []
                    ? null
                    : array_map(fn (Issue $i) => $i->toArray(), $result->warnings),
            ]);

            return [$summary, $revision];
        });

        $this->refreshCache();

        return new SaveResult($revision->id, $rendered, $summary, $result->warnings, false);
    }

    /**
     * The file as currently stored in the database.
     */
    public function currentContent(): string
    {
        $lines = Entry::query()->orderBy('position')->orderBy('id')->get()->map->toLine();

        return $this->renderer->render($lines);
    }

    /**
     * The text to serve at /app-ads.txt. '' means there are no entries.
     *
     * @throws ContentUnavailable when the database fails and nothing is cached
     */
    public function served(): string
    {
        try {
            $cached = $this->cache->get($this->cacheKey);
            if (is_string($cached)) {
                return $cached;
            }
        } catch (Throwable) {
            // Cache store down: fall through to the database.
        }

        try {
            $content = $this->currentContent();
        } catch (Throwable $e) {
            throw new ContentUnavailable('app-ads.txt could not be built', previous: $e);
        }

        try {
            $this->cache->forever($this->cacheKey, $content);
        } catch (Throwable) {
            // Serving matters more than caching.
        }

        return $content;
    }

    public function refreshCache(): void
    {
        $this->cache->forever($this->cacheKey, $this->currentContent());
    }

    public function latestRevision(): ?Revision
    {
        return Revision::query()->orderByDesc('id')->first();
    }

    private function connection(): ConnectionInterface
    {
        return (new Entry())->getConnection();
    }
}
