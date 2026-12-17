<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dm_message_likes')) {
            Schema::create('dm_message_likes', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('message_id');
                $table->unsignedBigInteger('conversation_id');
                $table->unsignedBigInteger('profile_id')->index();
                $table->string('ap_activity_id', 1024)->nullable();
                $table->char('ap_activity_hash', 64)->nullable()->unique();
                $table->boolean('unread')->default(false);
                $table->timestamps();

                $table->unique(['message_id', 'profile_id'], 'dm_message_likes_message_profile_unique');
                $table->index(['conversation_id', 'id'], 'dm_message_likes_conversation_index');
            });
        }

        if (Schema::hasColumn('dm_conversations', 'last_like_id')) {
            return;
        }

        Schema::table('dm_conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('last_like_id')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('dm_conversations', 'last_like_id')) {
            Schema::table('dm_conversations', function (Blueprint $table) {
                $table->dropColumn('last_like_id');
            });
        }

        Schema::dropIfExists('dm_message_likes');
    }
};
