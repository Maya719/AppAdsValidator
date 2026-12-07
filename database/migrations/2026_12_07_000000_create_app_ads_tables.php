<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('app-ads.tables.revisions', 'app_ads_revisions'), function (Blueprint $table) {
            $table->id();
            $table->longText('content');
            $table->string('source', 16);
            $table->unsignedBigInteger('restored_from_id')->nullable();
            $table->unsignedInteger('entries_count')->default(0);
            $table->json('warnings')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('app-ads.tables.revisions', 'app_ads_revisions'));
    }
};
