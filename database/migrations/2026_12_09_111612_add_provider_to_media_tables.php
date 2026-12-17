<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['media', 'group_media'] as $name) {
            if (Schema::hasColumn($name, 'provider')) {
                continue;
            }

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE `{$name}` ADD COLUMN `provider` VARCHAR(16) NULL, ADD COLUMN `provider_data` TEXT NULL, ALGORITHM=INSTANT");

                continue;
            }

            Schema::table($name, function (Blueprint $table) {
                $table->string('provider', 16)->nullable();
                $table->text('provider_data')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['media', 'group_media'] as $name) {
            if (! Schema::hasColumn($name, 'provider')) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['provider', 'provider_data']);
            });
        }
    }
};
