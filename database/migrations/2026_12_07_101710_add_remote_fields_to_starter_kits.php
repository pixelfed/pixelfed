<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('starter_kits', function (Blueprint $table) {
            $table->string('uri', 500)->nullable()->unique();
            $table->string('remote_url', 1000)->nullable();
            $table->string('domain')->nullable()->index();
            $table->boolean('remote_sensitive')->default(false);
            $table->string('remote_hash', 64)->nullable();
            $table->timestamp('last_fetched_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamp('fetch_failed_at')->nullable();
            $table->unsignedInteger('opens_count')->default(0);
        });

        Schema::table('remote_collection_actors', function (Blueprint $table) {
            $table->string('kits_url', 500)->nullable();
            $table->timestamp('kits_synced_at')->nullable();
        });

        Schema::create('remote_starter_kit_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('starter_kit_id');
            $table->unsignedInteger('position')->default(0);
            $table->string('uri', 500);
            $table->string('uri_hash', 64);
            $table->string('stamp', 500)->nullable();
            $table->unsignedBigInteger('profile_id')->nullable()->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();

            $table->unique(['starter_kit_id', 'uri_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_starter_kit_items');

        Schema::table('remote_collection_actors', function (Blueprint $table) {
            $table->dropColumn(['kits_url', 'kits_synced_at']);
        });

        Schema::table('starter_kits', function (Blueprint $table) {
            $table->dropUnique(['uri']);
            $table->dropIndex(['domain']);
            $table->dropColumn([
                'uri',
                'remote_url',
                'domain',
                'remote_sensitive',
                'remote_hash',
                'last_fetched_at',
                'last_viewed_at',
                'fetch_failed_at',
                'opens_count',
            ]);
        });
    }
};
