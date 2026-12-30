<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gated_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('status_id')->unique();
            $table->unsignedBigInteger('profile_id')->index();
            $table->unsignedBigInteger('circle_id')->nullable()->index();
            $table->string('container_url', 500)->nullable()->unique();
            $table->unsignedTinyInteger('reply_policy')->default(1);
            $table->boolean('hide_new_accounts')->default(false);
            $table->timestamp('locked_at')->nullable();
            $table->unsignedInteger('comments_count')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gated_conversations');
    }
};
