<?php

namespace Maya719\AppAds\Http\Controllers\Concerns;

use Closure;
use Illuminate\Http\JsonResponse;
use Maya719\AppAds\Exceptions\EmptyFileRefused;
use Maya719\AppAds\Exceptions\RevisionConflict;
use Maya719\AppAds\Exceptions\SaveInProgress;
use Maya719\AppAds\Exceptions\ValidationFailed;
use Maya719\AppAds\SaveResult;

trait SavesFile
{
    /**
     * Run a save and map the manager's exceptions to API responses.
     *
     * @param  Closure(): SaveResult  $save
     */
    protected function respondToSave(Closure $save): JsonResponse
    {
        try {
            return response()->json($save()->toArray());
        } catch (ValidationFailed $e) {
            return response()->json(['message' => $e->getMessage()] + $e->result->toArray(), 422);
        } catch (EmptyFileRefused $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (SaveInProgress $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (RevisionConflict $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'latest_revision_id' => $e->latestRevisionId,
            ], 409);
        }
    }
}
