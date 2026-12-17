<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('group_discover_hides')) {
            Schema::create('group_discover_hides', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('profile_id');
                $table->unsignedBigInteger('group_id')->index();
                $table->timestamps();
                $table->unique(['profile_id', 'group_id']);
            });
        }

        if (! Schema::hasIndex('group_posts', ['created_at'])) {
            Schema::table('group_posts', function (Blueprint $table) {
                $table->index('created_at');
            });
        }

        if (! Schema::hasIndex('group_members', ['created_at'])) {
            Schema::table('group_members', function (Blueprint $table) {
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('group_discover_hides');

        if (Schema::hasIndex('group_posts', ['created_at'])) {
            Schema::table('group_posts', function (Blueprint $table) {
                $table->dropIndex(['created_at']);
            });
        }

        if (Schema::hasIndex('group_members', ['created_at'])) {
            Schema::table('group_members', function (Blueprint $table) {
                $table->dropIndex(['created_at']);
            });
        }
    }
};
