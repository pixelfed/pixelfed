<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dm_messages', 'language')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `dm_messages` ADD COLUMN `language` VARCHAR(16) NULL, ALGORITHM=INSTANT');
            } else {
                Schema::table('dm_messages', function (Blueprint $table) {
                    $table->string('language', 16)->nullable();
                });
            }
        }

        foreach (['group_posts', 'group_comments'] as $name) {
            if (Schema::hasColumn($name, 'language')) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) {
                $table->string('language', 16)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['dm_messages', 'group_posts', 'group_comments'] as $name) {
            if (! Schema::hasColumn($name, 'language')) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('language');
            });
        }
    }
};
