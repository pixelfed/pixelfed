<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gated_conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('conversation_sequence')->default(0);
            $table->json('delivery_inboxes')->nullable();
        });

        Schema::table('gated_comments', function (Blueprint $table) {
            $table->unsignedBigInteger('comment_revision')->default(1);
            $table->unsignedBigInteger('conversation_sequence')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->json('delivery_inboxes')->nullable();
            $table->index(['conversation_id', 'state', 'conversation_sequence'], 'gated_collection_order');
            $table->index('authorization_url');
            $table->index('request_url');
        });

        Schema::create('gated_comment_events', function (Blueprint $table) {
            $table->unsignedBigInteger('conversation_id');
            $table->string('object_url', 500);
            $table->unsignedBigInteger('sequence');
            $table->unique(['conversation_id', 'object_url']);
        });

        Schema::create('gated_submissions', function (Blueprint $table) {
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('profile_id');
            $table->string('object_url', 500);
            $table->unique(['conversation_id', 'profile_id', 'object_url'], 'gated_cancelled_submission');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gated_submissions');
        Schema::dropIfExists('gated_comment_events');

        Schema::table('gated_comments', function (Blueprint $table) {
            $table->dropIndex('gated_collection_order');
            $table->dropIndex(['authorization_url']);
            $table->dropIndex(['request_url']);
            $table->dropColumn(['comment_revision', 'conversation_sequence', 'verified_at', 'delivery_inboxes']);
        });

        Schema::table('gated_conversations', function (Blueprint $table) {
            $table->dropColumn(['conversation_sequence', 'delivery_inboxes']);
        });
    }
};
