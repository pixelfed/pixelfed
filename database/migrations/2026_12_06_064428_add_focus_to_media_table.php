<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        if (Schema::hasColumn('media', 'focus_x')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `media` ADD COLUMN `focus_x` DECIMAL(3,2) NULL, ADD COLUMN `focus_y` DECIMAL(3,2) NULL, ALGORITHM=INSTANT');

            return;
        }

        Schema::table('media', function (Blueprint $table) {
            $table->decimal('focus_x', 3, 2)->nullable();
            $table->decimal('focus_y', 3, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn(['focus_x', 'focus_y']);
        });
    }
};
