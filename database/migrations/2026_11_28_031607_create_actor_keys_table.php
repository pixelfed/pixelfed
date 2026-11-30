<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('actor_keys')) {
            return;
        }

        Schema::create('actor_keys', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('profile_id')->nullable()->index();
            $table->boolean('instance_actor')->default(false)->index();
            $table->string('key_id')->unique();
            $table->string('algorithm', 32)->index();
            $table->text('public_key');
            $table->text('public_key_multibase')->nullable();
            $table->text('private_key')->nullable();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actor_keys');
    }
};
