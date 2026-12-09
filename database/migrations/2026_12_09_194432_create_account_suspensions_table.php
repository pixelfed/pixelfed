<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('account_suspensions')) {
            Schema::create('account_suspensions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('profile_id')->nullable()->index();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->text('reason')->nullable();
                $table->text('staff_note')->nullable();
                $table->boolean('appealable')->default(true);
                $table->timestamp('ends_at')->nullable()->index();
                $table->timestamp('lifted_at')->nullable();
                $table->unsignedBigInteger('lifted_by')->nullable();
                $table->string('lifted_via', 16)->nullable();
                $table->timestamp('deletion_requested_at')->nullable()->index();
                $table->timestamps();
                $table->index(['user_id', 'lifted_at']);
            });
        }

        if (! Schema::hasTable('account_suspension_appeals')) {
            Schema::create('account_suspension_appeals', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('suspension_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->text('message');
                $table->string('status', 16)->default('open');
                $table->unsignedBigInteger('handled_by')->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'created_at']);
            });
        }

        DB::table('users')
            ->where('status', 'suspended')
            ->select(['id', 'profile_id', 'updated_at'])
            ->orderBy('id')
            ->chunkById(500, function ($users) {
                $known = DB::table('account_suspensions')->whereIn('user_id', $users->pluck('id'))->whereNull('lifted_at')->pluck('user_id')->all();

                $rows = $users
                    ->reject(fn ($user) => in_array($user->id, $known))
                    ->map(fn ($user) => [
                        'user_id' => $user->id,
                        'profile_id' => $user->profile_id,
                        'appealable' => true,
                        'created_at' => $user->updated_at ?? now(),
                        'updated_at' => now(),
                    ])
                    ->values()
                    ->all();

                if ($rows !== []) {
                    DB::table('account_suspensions')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_suspension_appeals');
        Schema::dropIfExists('account_suspensions');
    }
};
