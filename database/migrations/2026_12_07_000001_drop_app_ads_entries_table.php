<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
 * Versions before 1.1.0 kept a parsed copy of the file in app_ads_entries.
 * Since 1.1.0 the file lives only in app_ads_revisions, so the old table is
 * dropped. It never held anything that is not also in a revision.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists(config('app-ads.tables.entries', 'app_ads_entries'));
    }

    public function down(): void
    {
        // Nothing to restore: the table is no longer used.
    }
};
