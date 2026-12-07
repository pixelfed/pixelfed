<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('notifications', 'message')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `notifications` ADD COLUMN `message` TEXT NULL, ALGORITHM=INSTANT');

            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            $table->text('message')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('notifications', 'message')) {
            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropColumn('message');
        });
    }
};
