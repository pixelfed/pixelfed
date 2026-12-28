<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('year_reviews')) {
            return;
        }

        Schema::create('year_reviews', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('profile_id');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('state')->default(0);
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedSmallInteger('version')->default(0);
            $table->json('payload')->nullable();
            $table->json('hidden')->nullable();
            $table->timestamp('built_at')->nullable();
            $table->timestamps();
            $table->unique(['profile_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('year_reviews');
    }
};
