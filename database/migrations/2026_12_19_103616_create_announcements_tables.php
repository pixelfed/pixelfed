<?php

use App\Services\AnnouncementService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('announcements')) {
            Schema::create('announcements', function (Blueprint $table) {
                $table->id();
                $table->string('key', 120)->unique();
                $table->string('title', 200);
                $table->text('body');
                $table->string('image')->nullable();
                $table->string('image_dark')->nullable();
                $table->string('image_alt', 500)->nullable();
                $table->json('buttons');
                $table->timestamp('accounts_created_before')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('announcement_responses')) {
            Schema::create('announcement_responses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('action', 40);
                $table->timestamp('created_at')->nullable();
                $table->unique(['announcement_id', 'user_id']);
            });
        }

        try {
            AnnouncementService::sync();
        } catch (Throwable $e) {
            Log::warning('Announcements were not synced after migrating', ['error' => $e->getMessage()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_responses');
        Schema::dropIfExists('announcements');
    }
};
