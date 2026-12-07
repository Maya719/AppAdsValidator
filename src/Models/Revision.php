<?php

namespace Maya719\AppAds\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A full copy of app-ads.txt as it was after a successful save.
 */
class Revision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'warnings' => 'array',
        'entries_count' => 'integer',
        'restored_from_id' => 'integer',
    ];

    public function getTable(): string
    {
        return config('app-ads.tables.revisions', 'app_ads_revisions');
    }
}
