<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('discover_settings', 'show_own_posts')) {
            return;
        }

        Schema::table('discover_settings', function (Blueprint $table) {
            $table->boolean('show_own_posts')->default(true);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('discover_settings', 'show_own_posts')) {
            return;
        }

        Schema::table('discover_settings', function (Blueprint $table) {
            $table->dropColumn('show_own_posts');
        });
    }
};
