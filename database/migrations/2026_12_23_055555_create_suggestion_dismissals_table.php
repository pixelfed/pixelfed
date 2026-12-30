<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suggestion_dismissals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('profile_id');
            $table->unsignedBigInteger('target_id')->index();
            $table->timestamp('dismissed_at')->index();
            $table->unique(['profile_id', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suggestion_dismissals');
    }
};
