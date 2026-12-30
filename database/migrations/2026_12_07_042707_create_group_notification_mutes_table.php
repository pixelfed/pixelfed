<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('group_notification_mutes')) {
            return;
        }

        Schema::create('group_notification_mutes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('profile_id');
            $table->unsignedBigInteger('group_id');
            $table->unsignedBigInteger('post_id')->index();
            $table->timestamps();
            $table->unique(['profile_id', 'post_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_notification_mutes');
    }
};
