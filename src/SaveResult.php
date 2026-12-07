<?php

namespace Maya719\AppAds;

use Maya719\AppAds\Parsing\Issue;
use Maya719\AppAds\Sync\SyncSummary;

final class SaveResult
{
    /**
     * @param  Issue[]  $warnings
     */
    public function __construct(
        public readonly ?int $revisionId,
        public readonly string $content,
        public readonly SyncSummary $summary,
        public readonly array $warnings,
        public readonly bool $dryRun,
    ) {
    }

    public function toArray(): array
    {
        return [
            'revision_id' => $this->revisionId,
            'content' => $this->content,
            'added' => $this->summary->added,
            'removed' => $this->summary->removed,
            'restored' => $this->summary->restored,
            'unchanged' => $this->summary->unchanged,
            'warnings' => array_map(fn (Issue $i) => $i->toArray(), $this->warnings),
            'dry_run' => $this->dryRun,
        ];
    }
}
