<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('starter_kit_reports')) {
            return;
        }

        Schema::create('starter_kit_reports', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('starter_kit_id');
            $table->unsignedBigInteger('profile_id')->index();
            $table->string('type', 24);
            $table->string('note', 500)->nullable();
            $table->boolean('open')->default(true);
            $table->string('outcome', 24)->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['starter_kit_id', 'open']);
            $table->index(['open', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('starter_kit_reports');
    }
};
