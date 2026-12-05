<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discover_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('profile_id')->unique();
            $table->boolean('personalized')->default(true);
            $table->timestamp('intro_seen_at')->nullable();
            $table->timestamp('reset_at')->nullable();
            $table->timestamps();
        });

        Schema::create('discover_feedback', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('profile_id');
            $table->string('kind', 16);
            $table->unsignedBigInteger('target_id');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->unique(['profile_id', 'kind', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discover_feedback');
        Schema::dropIfExists('discover_settings');
    }
};
