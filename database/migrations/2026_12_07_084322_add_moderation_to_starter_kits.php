<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @return array<string, array{0: string, 1: Closure(Blueprint): mixed}>
     */
    private function columns(): array
    {
        return [
            'hidden_at' => ['TIMESTAMP NULL', fn (Blueprint $table) => $table->timestamp('hidden_at')->nullable()],
            'staff_sensitive' => ['TINYINT(1) NOT NULL DEFAULT 0', fn (Blueprint $table) => $table->boolean('staff_sensitive')->default(false)],
            'follows_count' => ['INT UNSIGNED NOT NULL DEFAULT 0', fn (Blueprint $table) => $table->unsignedInteger('follows_count')->default(0)],
        ];
    }

    public function up(): void
    {
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        foreach ($this->columns() as $name => [$sql, $define]) {
            if (Schema::hasColumn('starter_kits', $name)) {
                continue;
            }

            if ($mysql) {
                DB::statement("ALTER TABLE `starter_kits` ADD COLUMN `{$name}` {$sql}, ALGORITHM=INSTANT");

                continue;
            }

            Schema::table('starter_kits', fn (Blueprint $table) => $define($table));
        }

        if (! Schema::hasTable('starter_kit_follows')) {
            Schema::create('starter_kit_follows', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('starter_kit_id');
                $table->unsignedBigInteger('profile_id');
                $table->unsignedBigInteger('target_id');
                $table->timestamp('created_at')->nullable()->index();

                $table->unique(['starter_kit_id', 'profile_id', 'target_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('starter_kit_follows');

        foreach (array_keys($this->columns()) as $name) {
            if (Schema::hasColumn('starter_kits', $name)) {
                Schema::table('starter_kits', fn (Blueprint $table) => $table->dropColumn($name));
            }
        }
    }
};
