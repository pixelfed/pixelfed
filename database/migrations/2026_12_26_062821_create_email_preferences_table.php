<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_preferences', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->boolean('weekly_digest')->default(false);
            $table->boolean('inactive_reminder')->default(true);
            $table->timestamp('digest_sent_at')->nullable();
            $table->timestamp('inactive_sent_at')->nullable();
            $table->timestamps();
            $table->index(['weekly_digest', 'digest_sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_preferences');
    }
};
