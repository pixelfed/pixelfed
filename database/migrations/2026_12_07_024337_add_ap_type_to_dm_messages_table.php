<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('dm_messages', 'ap_type')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `dm_messages` ADD COLUMN `ap_type` VARCHAR(16) NULL, ALGORITHM=INSTANT');

            return;
        }

        Schema::table('dm_messages', function (Blueprint $table) {
            $table->string('ap_type', 16)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('dm_messages', 'ap_type')) {
            return;
        }

        Schema::table('dm_messages', function (Blueprint $table) {
            $table->dropColumn('ap_type');
        });
    }
};
