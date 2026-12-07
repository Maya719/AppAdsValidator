<?php

namespace Maya719\AppAds\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Http\Controllers\Concerns\SavesFile;
use Maya719\AppAds\Models\Entry;
use Maya719\AppAds\Parsing\Line;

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
            'content' => $this->manager->currentContent(),
            'revision_id' => $revision?->id,
            'entries_count' => Entry::where('type', '!=', Line::COMMENT)->count(),
            'updated_at' => $revision?->created_at?->toIso8601String(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'content' => ['present', 'nullable', 'string', 'max:1048576'],
            'force' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
            'allow_empty' => ['sometimes', 'boolean'],
            'base_revision_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        return $this->respondToSave(fn () => $this->manager->save(
            (string) ($data['content'] ?? ''),
            force: (bool) ($data['force'] ?? false),
            dryRun: (bool) ($data['dry_run'] ?? false),
            allowEmpty: (bool) ($data['allow_empty'] ?? false),
            baseRevisionId: isset($data['base_revision_id']) ? (int) $data['base_revision_id'] : null,
            source: 'api',
        ));
    }
}
