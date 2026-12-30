<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['statuses', 'stories'];

    public function up(): void
    {
        $instant = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'local_only')) {
                continue;
            }

            if ($instant) {
                DB::statement("ALTER TABLE `{$name}` ADD COLUMN `local_only` TINYINT(1) NOT NULL DEFAULT 0, ALGORITHM=INSTANT");

                continue;
            }

            Schema::table($name, function (Blueprint $table) {
                $table->boolean('local_only')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasColumn($name, 'local_only')) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('local_only');
            });
        }
    }
};
