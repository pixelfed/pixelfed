<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('starter_kits', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('profile_id')->index();
            $table->string('name', 256);
            $table->string('description', 2048)->nullable();
            $table->string('language', 8)->nullable();
            $table->string('topic', 100)->nullable();
            $table->boolean('sensitive')->default(false);
            $table->boolean('discoverable')->default(true);
            $table->string('layout', 16)->default('cards');
            $table->timestamps();
        });

        Schema::create('starter_kit_items', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('starter_kit_id');
            $table->unsignedBigInteger('profile_id')->index();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedTinyInteger('state')->default(0);
            $table->string('activity_uri', 500)->nullable()->index();
            $table->string('approval_uri', 500)->nullable()->index();
            $table->unsignedBigInteger('feature_authorization_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['starter_kit_id', 'profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('starter_kit_items');
        Schema::dropIfExists('starter_kits');
    }
};
