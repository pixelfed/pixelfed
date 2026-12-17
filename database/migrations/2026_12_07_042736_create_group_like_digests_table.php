<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('group_like_digests')) {
            return;
        }

        Schema::create('group_like_digests', function (Blueprint $table) {
            $table->unsignedBigInteger('profile_id')->primary();
            $table->timestamp('sent_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_like_digests');
    }
};
