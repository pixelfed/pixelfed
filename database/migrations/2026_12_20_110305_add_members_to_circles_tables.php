<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circles', function (Blueprint $table) {
            $table->unsignedSmallInteger('members_count')->default(0);
        });

        Schema::table('circle_profiles', function (Blueprint $table) {
            $table->timestamp('muted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('circles', function (Blueprint $table) {
            $table->dropColumn('members_count');
        });

        Schema::table('circle_profiles', function (Blueprint $table) {
            $table->dropColumn('muted_at');
        });
    }
};
