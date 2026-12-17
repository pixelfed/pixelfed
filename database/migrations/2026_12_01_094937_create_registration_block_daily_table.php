<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_block_daily', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->date('day');
            $table->unsignedBigInteger('registration_block_id');
            $table->unsignedBigInteger('asn')->default(0);
            $table->boolean('is_login')->default(false);
            $table->unsignedInteger('hits')->default(0);

            $table->unique(['day', 'registration_block_id', 'asn', 'is_login'], 'registration_block_daily_unique');
            $table->index('registration_block_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_block_daily');
    }
};
