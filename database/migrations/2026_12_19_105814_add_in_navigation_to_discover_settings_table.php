<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('discover_settings', 'in_navigation')) {
            return;
        }

        Schema::table('discover_settings', function (Blueprint $table) {
            $table->boolean('in_navigation')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('discover_settings', 'in_navigation')) {
            return;
        }

        Schema::table('discover_settings', function (Blueprint $table) {
            $table->dropColumn('in_navigation');
        });
    }
};
