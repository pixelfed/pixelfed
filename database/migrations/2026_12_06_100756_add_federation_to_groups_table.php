<?php

use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupHandleService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->string('slug', 30)->nullable()->unique()->after('name');
            $table->text('public_key')->nullable();
            $table->text('private_key')->nullable();
        });

        Schema::table('group_members', function (Blueprint $table) {
            $table->string('activity_id')->nullable();
        });

        Schema::table('actor_keys', function (Blueprint $table) {
            $table->unsignedBigInteger('group_id')->nullable()->index()->after('profile_id');
        });

        DB::table('groups')
            ->where('local', true)
            ->where('local_only', false)
            ->update(['activitypub' => true]);

        DB::table('groups')
            ->where('local', true)
            ->whereNull('slug')
            ->orderBy('id')
            ->select(['id', 'name'])
            ->chunkById(200, function ($groups) {
                foreach ($groups as $group) {
                    DB::table('groups')
                        ->where('id', $group->id)
                        ->update(['slug' => GroupHandleService::fromName($group->name, (int) $group->id)]);
                    GroupApiService::del($group->id);
                }
            });
    }

    public function down(): void
    {
        Schema::table('actor_keys', function (Blueprint $table) {
            $table->dropIndex(['group_id']);
            $table->dropColumn('group_id');
        });

        Schema::table('group_members', function (Blueprint $table) {
            $table->dropColumn('activity_id');
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'public_key', 'private_key']);
        });
    }
};
