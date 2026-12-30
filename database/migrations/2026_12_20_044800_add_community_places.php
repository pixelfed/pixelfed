<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            if (! Schema::hasColumn('places', 'source')) {
                $table->string('source', 16)->default('official')->index();
            }
            if (! Schema::hasColumn('places', 'status')) {
                $table->string('status', 16)->default('approved')->index();
            }
            if (! Schema::hasColumn('places', 'approximate')) {
                $table->boolean('approximate')->default(false);
            }
            if (! Schema::hasColumn('places', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->index();
            }
            if (! Schema::hasColumn('places', 'merged_into')) {
                $table->unsignedBigInteger('merged_into')->nullable();
            }
            if (! Schema::hasColumn('places', 'reviewed_by')) {
                $table->unsignedBigInteger('reviewed_by')->nullable();
            }
            if (! Schema::hasColumn('places', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable();
            }
        });

        if (! Schema::hasTable('place_suggestions')) {
            Schema::create('place_suggestions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('place_id')->index();
                $table->unsignedBigInteger('profile_id')->index();
                $table->string('name', 60)->nullable();
                $table->char('country_code', 2)->nullable();
                $table->string('admin1_code', 20)->nullable();
                $table->string('note', 200)->nullable();
                $table->string('status', 16)->default('open')->index();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('place_suggestions');

        Schema::table('places', function (Blueprint $table) {
            foreach (['source', 'status', 'created_by'] as $indexed) {
                if (Schema::hasColumn('places', $indexed)) {
                    $table->dropIndex([$indexed]);
                }
            }
        });

        Schema::table('places', function (Blueprint $table) {
            foreach (['source', 'status', 'approximate', 'created_by', 'merged_into', 'reviewed_by', 'reviewed_at'] as $column) {
                if (Schema::hasColumn('places', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
