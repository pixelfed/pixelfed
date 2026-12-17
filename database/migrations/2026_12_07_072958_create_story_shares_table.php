<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('story_shares')) {
            return;
        }

        Schema::create('story_shares', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('story_id')->unique();
            $table->unsignedBigInteger('status_id')->index();
            $table->unsignedBigInteger('status_profile_id')->index();
            $table->unsignedBigInteger('profile_id')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_shares');
    }
};
