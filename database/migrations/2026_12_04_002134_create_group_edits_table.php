<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('group_edits')) {
            Schema::create('group_edits', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('group_id')->index();
                $table->unsignedBigInteger('profile_id')->index();
                $table->string('item_type', 16);
                $table->unsignedBigInteger('item_id');
                $table->text('caption')->nullable();
                $table->text('spoiler_text')->nullable();
                $table->boolean('is_nsfw')->default(false);
                $table->json('media')->nullable();
                $table->timestamps();
                $table->index(['item_type', 'item_id']);
            });
        }

        foreach (['group_posts', 'group_comments'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'edited_at')) {
                    $table->timestamp('edited_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['group_posts', 'group_comments'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (Schema::hasColumn($name, 'edited_at')) {
                    $table->dropColumn('edited_at');
                }
            });
        }

        Schema::dropIfExists('group_edits');
    }
};
