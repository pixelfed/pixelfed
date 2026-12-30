<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gated_conversations', function (Blueprint $table) {
            $table->json('audience')->nullable()->after('container_url');
        });
    }

    public function down(): void
    {
        Schema::table('gated_conversations', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
