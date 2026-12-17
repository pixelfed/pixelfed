<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quote_posts')) {
            return;
        }

        Schema::create('quote_posts', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('status_id')->unique();
            $table->unsignedBigInteger('profile_id')->index();
            $table->unsignedBigInteger('quoted_status_id')->nullable()->index();
            $table->unsignedBigInteger('quoted_profile_id')->nullable()->index();
            $table->string('quoted_url', 500);
            $table->string('state', 20)->default('pending')->index();
            $table->string('approval_url', 500)->nullable()->index();
            $table->string('request_url', 500)->nullable()->index();
            $table->unsignedBigInteger('quote_authorization_id')->nullable()->index();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_posts');
    }
};
