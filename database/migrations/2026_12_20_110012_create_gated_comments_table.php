<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gated_comments', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('status_id')->nullable()->unique();
            $table->string('object_url', 500);
            $table->unsignedBigInteger('profile_id');
            $table->string('parent_url', 500)->nullable();
            $table->unsignedTinyInteger('state')->default(0);
            $table->string('request_url', 500)->nullable();
            $table->string('authorization_url', 500)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('event_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'object_url']);
            $table->index(['conversation_id', 'state', 'id']);
            $table->index(['profile_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gated_comments');
    }
};
