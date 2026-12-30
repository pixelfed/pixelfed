<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BATCH = 5000;

    public function up(): void
    {
        if (! Schema::hasColumn('group_members', 'last_seen_at')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `group_members` ADD COLUMN `last_seen_at` TIMESTAMP NULL, ALGORITHM=INSTANT');
            } else {
                Schema::table('group_members', function (Blueprint $table) {
                    $table->timestamp('last_seen_at')->nullable();
                });
            }
        }

        $now = now();
        $last = 0;
        $max = (int) DB::table('group_members')->max('id');

        while ($last < $max) {
            DB::table('group_members')
                ->where('id', '>', $last)
                ->where('id', '<=', $last + self::BATCH)
                ->whereNull('last_seen_at')
                ->update(['last_seen_at' => $now]);

            $last += self::BATCH;
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('group_members', 'last_seen_at')) {
            Schema::table('group_members', function (Blueprint $table) {
                $table->dropColumn('last_seen_at');
            });
        }
    }
};
