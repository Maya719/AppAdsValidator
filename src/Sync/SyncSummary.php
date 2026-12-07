<?php

namespace Maya719\AppAds\Sync;

/**
 * Counts of record and variable lines affected by a sync (comments are not counted).
 */
final class SyncSummary
{
    public function __construct(
        public readonly int $added,
        public readonly int $removed,
        public readonly int $restored,
        public readonly int $unchanged,
    ) {
    }
}
