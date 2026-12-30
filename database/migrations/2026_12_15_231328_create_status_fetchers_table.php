<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('status_fetchers')) {
            return;
        }

        Schema::create('status_fetchers', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('status_id');
            $table->string('domain', 255);
            $table->string('inbox', 2048);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['status_id', 'domain'], 'status_fetchers_status_domain_unique');
            $table->index('fetched_at', 'status_fetchers_fetched_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_fetchers');
    }
};
