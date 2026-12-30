<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('profile_fields')) {
            return;
        }

        Schema::create('profile_fields', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('profile_id');
            $table->string('kind', 16);
            $table->unsignedTinyInteger('position');
            $table->string('name', 255);
            $table->string('value', 255);
            $table->string('url', 2048)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('check_error', 32)->nullable();
            $table->timestamps();

            $table->unique(['profile_id', 'kind', 'position'], 'profile_fields_profile_kind_position_unique');
            $table->index('checked_at', 'profile_fields_checked_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_fields');
    }
};
