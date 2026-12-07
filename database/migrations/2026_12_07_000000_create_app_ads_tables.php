<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('app-ads.tables.entries', 'app_ads_entries'), function (Blueprint $table) {
            $table->id();
            $table->string('type', 16);
            $table->unsignedInteger('position')->default(0)->index();
            $table->string('domain')->nullable();
            $table->string('publisher_id')->nullable();
            $table->string('relationship', 16)->nullable();
            $table->string('cert_authority_id')->nullable();
            $table->text('extension')->nullable();
            $table->string('variable_name', 32)->nullable();
            $table->text('variable_value')->nullable();
            $table->text('comment')->nullable();
            $table->string('dedupe_key')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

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
        Schema::dropIfExists(config('app-ads.tables.entries', 'app_ads_entries'));
    }
};
