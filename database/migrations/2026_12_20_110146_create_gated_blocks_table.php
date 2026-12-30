<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gated_blocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_profile_id');
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->unsignedBigInteger('target_profile_id')->nullable();
            $table->string('target_domain', 255)->nullable();
            $table->timestamps();

            $table->index(['owner_profile_id', 'target_profile_id']);
            $table->index(['owner_profile_id', 'target_domain']);
            $table->index('conversation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gated_blocks');
    }
};
