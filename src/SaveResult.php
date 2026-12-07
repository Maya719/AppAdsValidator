<?php

namespace Maya719\AppAds;

final class SaveResult
{
    public function __construct(
        public readonly int $revisionId,
        public readonly string $content,
        public readonly int $entriesCount,
    ) {
    }

    /**
     * @return array{revision_id: int, content: string, entries_count: int}
     */
    public function toArray(): array
    {
        return [
            'revision_id' => $this->revisionId,
            'content' => $this->content,
            'entries_count' => $this->entriesCount,
        ];
    }
}
