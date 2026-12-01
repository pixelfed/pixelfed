<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('slug', 64)->unique();
            $table->string('name', 60);
            $table->string('description', 160)->nullable();
            $table->json('permissions')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('staff_role_user', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('staff_role_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['staff_role_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('action', 64);
            $table->string('target_type', 32)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index(['target_type', 'target_id']);
            $table->index('action');
        });

        $now = now();

        DB::table('staff_roles')->insert([
            [
                'slug' => 'moderator',
                'name' => 'Moderator',
                'description' => 'Reports, accounts and onboarding',
                'permissions' => json_encode(['reports', 'autospam', 'appeals', 'messages', 'users.view', 'users.act', 'onboarding', 'posts', 'hashtags']),
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'stories-manager',
                'name' => 'Stories manager',
                'description' => 'Looks after stories',
                'permissions' => json_encode(['stories', 'users.view']),
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'groups-manager',
                'name' => 'Groups manager',
                'description' => 'Looks after groups',
                'permissions' => json_encode(['groups', 'users.view']),
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('staff_role_user');
        Schema::dropIfExists('staff_roles');
    }
};
