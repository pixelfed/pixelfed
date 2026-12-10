<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('group_posts') && ! Schema::hasIndex('group_posts', ['group_id', 'created_at'])) {
            Schema::table('group_posts', function (Blueprint $table) {
                $table->index(['group_id', 'created_at']);
            });
        }

        if (Schema::hasTable('group_comments') && ! Schema::hasIndex('group_comments', ['status_id', 'created_at'])) {
            Schema::table('group_comments', function (Blueprint $table) {
                $table->index(['status_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('group_posts') && Schema::hasIndex('group_posts', ['group_id', 'created_at'])) {
            Schema::table('group_posts', function (Blueprint $table) {
                $table->dropIndex(['group_id', 'created_at']);
            });
        }

        if (Schema::hasTable('group_comments') && Schema::hasIndex('group_comments', ['status_id', 'created_at'])) {
            Schema::table('group_comments', function (Blueprint $table) {
                $table->dropIndex(['status_id', 'created_at']);
            });
        }
    }
};
