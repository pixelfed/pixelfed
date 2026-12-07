<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_posts', function (Blueprint $table) {
            $table->mediumText('rendered')->nullable()->after('caption');
        });

        Schema::table('group_comments', function (Blueprint $table) {
            $table->text('rendered')->nullable()->after('caption');
        });
    }

    public function down(): void
    {
        Schema::table('group_posts', function (Blueprint $table) {
            $table->dropColumn('rendered');
        });

        Schema::table('group_comments', function (Blueprint $table) {
            $table->dropColumn('rendered');
        });
    }
};
