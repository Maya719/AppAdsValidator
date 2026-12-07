<?php

namespace Maya719\AppAds\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Http\Controllers\Concerns\SavesFile;

class FileController
{
    use SavesFile;

    public function __construct(private readonly AppAdsManager $manager)
    {
    }

    public function show(): JsonResponse
    {
        $revision = $this->manager->latestRevision();

        return response()->json([
            'content' => (string) $revision?->content,
            'revision_id' => $revision?->id,
            'entries_count' => (int) $revision?->entries_count,
            'updated_at' => $revision?->created_at?->toIso8601String(),
        ]);
    }

    /**
     * Save the textarea exactly as sent.
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'content' => ['present', 'nullable', 'string', 'max:1048576'],
            'allow_empty' => ['sometimes', 'boolean'],
            'base_revision_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        return $this->respondToSave(fn () => $this->manager->save(
            (string) ($data['content'] ?? ''),
            allowEmpty: (bool) ($data['allow_empty'] ?? false),
            baseRevisionId: isset($data['base_revision_id']) ? (int) $data['base_revision_id'] : null,
            source: 'api',
        ));
    }
}
