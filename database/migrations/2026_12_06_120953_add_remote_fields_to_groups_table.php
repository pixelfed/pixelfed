<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('acct')->nullable()->index();
            $table->string('domain')->nullable()->index();
            $table->timestamp('remote_fetched_at')->nullable();
            $table->index('remote_url');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropIndex(['remote_url']);
            $table->dropIndex(['actor_id']);
            $table->dropIndex(['acct']);
            $table->dropIndex(['domain']);
            $table->dropColumn(['actor_id', 'acct', 'domain', 'remote_fetched_at']);
        });
    }
};
