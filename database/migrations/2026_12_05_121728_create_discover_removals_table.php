<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discover_removals', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->unsignedBigInteger('target_id');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['kind', 'target_id']);
        });

        Schema::table('discover_settings', function (Blueprint $table) {
            $table->timestamp('personal_at')->nullable()->index();
        });

        if (Schema::hasTable('staff_roles')) {
            foreach (DB::table('staff_roles')->get(['id', 'permissions']) as $role) {
                $permissions = is_string($role->permissions) ? (json_decode($role->permissions, true) ?: []) : [];

                if (in_array('hashtags', $permissions, true) && ! in_array('discover', $permissions, true)) {
                    $permissions[] = 'discover';
                    DB::table('staff_roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($permissions))]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('discover_settings', function (Blueprint $table) {
            $table->dropIndex(['personal_at']);
            $table->dropColumn('personal_at');
        });

        Schema::dropIfExists('discover_removals');
    }
};
