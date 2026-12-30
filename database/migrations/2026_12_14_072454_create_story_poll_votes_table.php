<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('story_poll_votes')) {
            return;
        }

        Schema::create('story_poll_votes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('story_id');
            $table->unsignedBigInteger('profile_id')->index();
            $table->unsignedTinyInteger('choice');
            $table->timestamps();
            $table->unique(['story_id', 'profile_id']);
            $table->index(['story_id', 'choice']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_poll_votes');
    }
};
