<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sensitive_profiles')) {
            return;
        }

        Schema::create('sensitive_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('profile_id')->unique();
            $table->boolean('nudity')->default(false);
            $table->boolean('sexual')->default(false);
            $table->boolean('violence')->default(false);
            $table->boolean('other')->default(false);
            $table->string('note', 40)->nullable();
            $table->unsignedBigInteger('set_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensitive_profiles');
    }
};
