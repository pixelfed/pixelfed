<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('profiles', 'actor_type')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `profiles` ADD COLUMN `actor_type` VARCHAR(16) NULL, ALGORITHM=INSTANT');

            return;
        }

        Schema::table('profiles', function (Blueprint $table) {
            $table->string('actor_type', 16)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('profiles', 'actor_type')) {
            return;
        }

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('actor_type');
        });
    }
};
