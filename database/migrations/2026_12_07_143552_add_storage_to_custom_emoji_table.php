<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_emoji', function (Blueprint $table) {
            $table->string('disk', 64)->nullable();
            $table->string('hash', 64)->nullable()->index();
            $table->unsignedInteger('size')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('original_size')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('custom_emoji', function (Blueprint $table) {
            $table->dropIndex(['hash']);
            $table->dropColumn(['disk', 'hash', 'size', 'width', 'height', 'original_size']);
        });
    }
};
