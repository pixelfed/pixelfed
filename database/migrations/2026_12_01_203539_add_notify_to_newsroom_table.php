<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsroom', function (Blueprint $table) {
            if (! Schema::hasColumn('newsroom', 'notify')) {
                $table->boolean('notify')->default(false);
            }
            if (! Schema::hasColumn('newsroom', 'notified_at')) {
                $table->timestamp('notified_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('newsroom', function (Blueprint $table) {
            if (Schema::hasColumn('newsroom', 'notified_at')) {
                $table->dropColumn('notified_at');
            }
            if (Schema::hasColumn('newsroom', 'notify')) {
                $table->dropColumn('notify');
            }
        });
    }
};
