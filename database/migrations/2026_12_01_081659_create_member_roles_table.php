<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('slug', 32)->unique();
            $table->string('name', 60);
            $table->string('description', 160)->nullable();
            $table->json('permissions')->nullable();
            $table->timestamps();
        });

        $now = now();
        $all = ['post', 'stories', 'links', 'public', 'comment', 'like', 'follow', 'dm', 'discover', 'trending'];

        DB::table('member_roles')->insert([
            [
                'slug' => 'member',
                'name' => 'Member',
                'description' => 'Everyone after their first week',
                'permissions' => json_encode($all),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'new',
                'name' => 'New member',
                'description' => 'The first 7 days after joining',
                'permissions' => json_encode(['post', 'stories', 'public', 'comment', 'like', 'follow', 'discover']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'limited',
                'name' => 'Limited',
                'description' => 'Set by staff after a report',
                'permissions' => json_encode(['post', 'like', 'follow']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('member_roles');
    }
};
