<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('media', 'palette')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `media` ADD COLUMN `palette` VARCHAR(18) NULL, ALGORITHM=INSTANT');

            return;
        }

        Schema::table('media', function (Blueprint $table) {
            $table->string('palette', 18)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('media', 'palette')) {
            return;
        }

        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('palette');
        });
    }
};
