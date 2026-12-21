<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circles', function (Blueprint $table) {
            $table->string('remote_url', 500)->nullable()->unique();
            $table->timestamp('last_status_at')->nullable();
            $table->timestamp('fetched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('circles', function (Blueprint $table) {
            $table->dropUnique(['remote_url']);
            $table->dropColumn(['remote_url', 'last_status_at', 'fetched_at']);
        });
    }
};
