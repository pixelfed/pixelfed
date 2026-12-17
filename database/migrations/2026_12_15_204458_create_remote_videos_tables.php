<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remote_videos')) {
            Schema::create('remote_videos', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('status_id')->unique();
                $table->unsignedBigInteger('profile_id')->index();
                $table->unsignedBigInteger('channel_profile_id')->nullable()->index();
                $table->string('provider', 32);
                $table->string('title', 255);
                $table->string('watch_url', 2048);
                $table->string('embed_url', 2048)->nullable();
                $table->string('thumbnail_url', 2048)->nullable();
                $table->unsignedSmallInteger('thumbnail_width')->nullable();
                $table->unsignedSmallInteger('thumbnail_height')->nullable();
                $table->decimal('aspect_ratio', 8, 4)->nullable();
                $table->unsignedInteger('duration')->nullable();
                $table->boolean('is_live')->default(false);
                $table->unsignedBigInteger('views')->default(0);
                $table->unsignedTinyInteger('comments_policy')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('remote_video_channels')) {
            Schema::create('remote_video_channels', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('profile_id')->unique();
                $table->unsignedBigInteger('owner_profile_id')->nullable()->index();
                $table->string('owner_url', 2048)->nullable();
                $table->string('provider', 32);
                $table->timestamp('backfilled_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('reply_approvals')) {
            Schema::create('reply_approvals', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('status_id')->unique();
                $table->unsignedBigInteger('parent_status_id')->index();
                $table->unsignedBigInteger('root_status_id')->index();
                $table->unsignedBigInteger('approver_profile_id')->index();
                $table->string('state', 16);
                $table->string('approval_url', 2048)->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reply_approvals');
        Schema::dropIfExists('remote_video_channels');
        Schema::dropIfExists('remote_videos');
    }
};
