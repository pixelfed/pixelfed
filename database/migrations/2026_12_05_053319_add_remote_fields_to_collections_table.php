<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->string('uri', 500)->nullable()->unique();
            $table->string('remote_url', 1000)->nullable();
            $table->unsignedInteger('total_items')->nullable();
            $table->string('remote_updated', 64)->nullable();
            $table->string('remote_hash', 64)->nullable();
            $table->string('remote_etag')->nullable();
            $table->timestamp('last_fetched_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamp('fetch_failed_at')->nullable();
        });

        Schema::create('remote_collection_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('collection_id')->index();
            $table->unsignedInteger('position');
            $table->string('uri', 500);
            $table->string('uri_hash', 64);
            $table->unsignedBigInteger('status_id')->nullable()->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();

            $table->unique(['collection_id', 'uri_hash']);
        });

        Schema::create('remote_collection_actors', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('profile_id')->unique();
            $table->string('collections_url', 500)->nullable();
            $table->string('pinned_url', 500)->nullable();
            $table->json('pinned_ids')->nullable();
            $table->timestamp('collections_synced_at')->nullable();
            $table->timestamp('pinned_synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_collection_actors');
        Schema::dropIfExists('remote_collection_items');

        Schema::table('collections', function (Blueprint $table) {
            $table->dropUnique(['uri']);
            $table->dropColumn([
                'uri',
                'remote_url',
                'total_items',
                'remote_updated',
                'remote_hash',
                'remote_etag',
                'last_fetched_at',
                'last_viewed_at',
                'fetch_failed_at',
            ]);
        });
    }
};
