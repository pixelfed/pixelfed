<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('group_members', 'notify_level')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `group_members` ADD COLUMN `notify_level` VARCHAR(12) NULL, ADD COLUMN `notify_types` TEXT NULL, ALGORITHM=INSTANT');

            return;
        }

        Schema::table('group_members', function (Blueprint $table) {
            $table->string('notify_level', 12)->nullable();
            $table->text('notify_types')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('group_members', 'notify_level')) {
            return;
        }

        Schema::table('group_members', function (Blueprint $table) {
            $table->dropColumn(['notify_level', 'notify_types']);
        });
    }
};
