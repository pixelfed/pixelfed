<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_posts', function (Blueprint $table) {
            $table->string('title', 200)->nullable();
        });

        Schema::table('group_edits', function (Blueprint $table) {
            $table->string('title', 200)->nullable();
        });

        Schema::table('group_likes', function (Blueprint $table) {
            $table->string('activity_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('group_likes', function (Blueprint $table) {
            $table->dropIndex(['activity_id']);
            $table->dropColumn('activity_id');
        });

        Schema::table('group_edits', function (Blueprint $table) {
            $table->dropColumn('title');
        });

        Schema::table('group_posts', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};
