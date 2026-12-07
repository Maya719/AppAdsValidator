<?php

namespace Maya719\AppAds\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Http\Controllers\Concerns\SavesFile;
use Maya719\AppAds\Models\Revision;

class RevisionController
{
    use SavesFile;

    public function index(): JsonResponse
    {
        $page = Revision::query()
            ->select(['id', 'source', 'restored_from_id', 'entries_count', 'created_at'])
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        $revision = Revision::findOrFail($id);

        return response()->json($revision->only([
            'id', 'source', 'restored_from_id', 'entries_count', 'warnings', 'content', 'created_at',
        ]));
    }

    /**
     * Re-save an old revision through the normal save pipeline.
     */
    public function restore(Request $request, AppAdsManager $manager, int $id): JsonResponse
    {
        $data = $request->validate([
            'force' => ['sometimes', 'boolean'],
            'allow_empty' => ['sometimes', 'boolean'],
        ]);

        $revision = Revision::findOrFail($id);

        return $this->respondToSave(fn () => $manager->save(
            $revision->content,
            force: (bool) ($data['force'] ?? false),
            allowEmpty: (bool) ($data['allow_empty'] ?? false),
            source: 'restore',
            restoredFromId: $revision->id,
        ));
    }
}
