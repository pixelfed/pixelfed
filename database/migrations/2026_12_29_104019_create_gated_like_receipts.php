<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gated_like_receipts', function (Blueprint $table) {
            $table->char('activity_key', 64)->primary();
            $table->unsignedBigInteger('profile_id');
            $table->unsignedBigInteger('status_id')->index();
            $table->unsignedBigInteger('like_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gated_like_receipts');
    }
};
