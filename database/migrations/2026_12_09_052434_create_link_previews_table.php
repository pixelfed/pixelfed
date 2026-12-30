<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('link_previews')) {
            Schema::create('link_previews', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->text('url');
                $table->char('url_hash', 64)->unique();
                $table->string('host')->index();
                $table->string('kind', 16)->nullable();
                $table->unsignedBigInteger('object_id')->nullable();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('state', 16)->default('pending');
                $table->string('error', 32)->nullable();
                $table->string('title', 300)->nullable();
                $table->string('description', 500)->nullable();
                $table->string('site_name', 120)->nullable();
                $table->string('image_disk', 32)->nullable();
                $table->string('image_path')->nullable()->index();
                $table->text('image_url')->nullable();
                $table->unsignedSmallInteger('image_width')->nullable();
                $table->unsignedSmallInteger('image_height')->nullable();
                $table->string('blurhash', 64)->nullable();
                $table->unsignedTinyInteger('failures')->default(0);
                $table->timestamp('fetched_at')->nullable();
                $table->timestamp('refresh_after')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('link_preview_usages')) {
            Schema::create('link_preview_usages', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('link_preview_id')->index();
                $table->string('linkable_type', 32);
                $table->unsignedBigInteger('linkable_id');
                $table->unsignedTinyInteger('position');
                $table->unique(['linkable_type', 'linkable_id', 'position']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('link_preview_usages');
        Schema::dropIfExists('link_previews');
    }
};
