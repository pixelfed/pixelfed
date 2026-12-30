<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('group_polls')) {
            Schema::create('group_polls', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('group_id')->index();
                $table->unsignedBigInteger('group_post_id')->unique();
                $table->unsignedBigInteger('profile_id')->index();
                $table->json('options');
                $table->json('counts');
                $table->boolean('multiple')->default(false);
                $table->string('voters', 16)->default('private');
                $table->unsignedInteger('voters_count')->default(0);
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('closed_at')->nullable();
                $table->boolean('remote')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('group_poll_votes')) {
            Schema::create('group_poll_votes', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('group_poll_id');
                $table->unsignedBigInteger('group_post_id')->index();
                $table->unsignedBigInteger('profile_id')->index();
                $table->unsignedTinyInteger('choice');
                $table->boolean('named')->default(true);
                $table->string('uri')->nullable();
                $table->timestamps();
                $table->unique(['group_poll_id', 'profile_id', 'choice']);
                $table->index(['group_poll_id', 'choice']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('group_poll_votes');
        Schema::dropIfExists('group_polls');
    }
};
