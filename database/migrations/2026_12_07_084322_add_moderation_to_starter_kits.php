<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('starter_kits', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable();
            $table->boolean('staff_sensitive')->default(false);
            $table->unsignedInteger('follows_count')->default(0);
        });

        Schema::create('starter_kit_follows', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('starter_kit_id');
            $table->unsignedBigInteger('profile_id');
            $table->unsignedBigInteger('target_id');
            $table->timestamp('created_at')->nullable()->index();

            $table->unique(['starter_kit_id', 'profile_id', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('starter_kit_follows');

        Schema::table('starter_kits', function (Blueprint $table) {
            $table->dropColumn(['hidden_at', 'staff_sensitive', 'follows_count']);
        });
    }
};
