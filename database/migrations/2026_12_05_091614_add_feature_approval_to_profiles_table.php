<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('profiles', 'feature_approval')) {
            return;
        }

        Schema::table('profiles', function (Blueprint $table) {
            $table->json('feature_approval')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('profiles', 'feature_approval')) {
            return;
        }

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('feature_approval');
        });
    }
};
