<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_posts', function (Blueprint $table) {
            $table->timestamp('pinned_at')->nullable();
            $table->index(['group_id', 'pinned_at']);
        });
    }

    public function down(): void
    {
        Schema::table('group_posts', function (Blueprint $table) {
            $table->dropIndex(['group_id', 'pinned_at']);
            $table->dropColumn('pinned_at');
        });
    }
};
