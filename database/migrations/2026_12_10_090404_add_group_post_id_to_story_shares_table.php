<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('story_shares') || Schema::hasColumn('story_shares', 'group_post_id')) {
            return;
        }

        Schema::table('story_shares', function (Blueprint $table) {
            $table->unsignedBigInteger('status_id')->nullable()->change();
            $table->unsignedBigInteger('group_post_id')->nullable()->index()->after('status_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('story_shares') || ! Schema::hasColumn('story_shares', 'group_post_id')) {
            return;
        }

        DB::table('story_shares')->whereNotNull('group_post_id')->delete();

        Schema::table('story_shares', function (Blueprint $table) {
            $table->dropIndex(['group_post_id']);
            $table->dropColumn('group_post_id');
            $table->unsignedBigInteger('status_id')->nullable(false)->change();
        });
    }
};
