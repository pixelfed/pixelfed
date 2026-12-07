<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('media', 'is_gifv')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `media` ADD COLUMN `is_gifv` TINYINT(1) NULL, ALGORITHM=INSTANT');

            return;
        }

        Schema::table('media', function (Blueprint $table) {
            $table->boolean('is_gifv')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('media', 'is_gifv')) {
            return;
        }

        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('is_gifv');
        });
    }
};
