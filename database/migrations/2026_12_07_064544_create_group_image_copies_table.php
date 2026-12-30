<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('group_image_copies')) {
            return;
        }

        Schema::create('group_image_copies', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('group_id');
            $table->string('kind', 8);
            $table->unsignedBigInteger('item_id')->default(0);
            $table->string('source_url', 2048);
            $table->string('disk', 32)->nullable();
            $table->string('path', 255)->nullable();
            $table->string('url', 1024)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->boolean('failed')->default(false);
            $table->timestamps();
            $table->unique(['group_id', 'kind', 'item_id']);
            $table->index(['kind', 'created_at']);
            $table->index('failed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_image_copies');
    }
};
