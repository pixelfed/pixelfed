<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            if (! Schema::hasColumn('places', 'geonames_id')) {
                $table->unsignedInteger('geonames_id')->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('places', 'country_code')) {
                $table->char('country_code', 2)->nullable()->after('country');
            }
            if (! Schema::hasColumn('places', 'admin1_code')) {
                $table->string('admin1_code', 20)->nullable()->after('country_code');
            }
            if (! Schema::hasColumn('places', 'search_name')) {
                $table->string('search_name', 191)->nullable()->index()->after('name');
            }
            if (! Schema::hasColumn('places', 'population')) {
                $table->unsignedInteger('population')->nullable()->after('long');
            }
        });

        if (! Schema::hasIndex('places', ['country_code', 'admin1_code'])) {
            Schema::table('places', function (Blueprint $table) {
                $table->index(['country_code', 'admin1_code']);
            });
        }

        if (Schema::hasIndex('places', ['slug', 'country', 'lat', 'long'], 'unique')) {
            Schema::table('places', function (Blueprint $table) {
                $table->dropUnique(['slug', 'country', 'lat', 'long']);
            });
        }

        if (! Schema::hasTable('place_regions')) {
            Schema::create('place_regions', function (Blueprint $table) {
                $table->id();
                $table->char('country_code', 2);
                $table->string('code', 20);
                $table->string('name');
                $table->decimal('lat', 9, 6)->nullable();
                $table->decimal('lng', 9, 6)->nullable();
                $table->unique(['country_code', 'code']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('place_regions');

        if (Schema::hasIndex('places', ['country_code', 'admin1_code'])) {
            Schema::table('places', function (Blueprint $table) {
                $table->dropIndex(['country_code', 'admin1_code']);
            });
        }

        Schema::table('places', function (Blueprint $table) {
            foreach (['geonames_id', 'country_code', 'admin1_code', 'search_name', 'population'] as $column) {
                if (Schema::hasColumn('places', $column)) {
                    if ($column === 'geonames_id') {
                        $table->dropUnique(['geonames_id']);
                    }
                    if ($column === 'search_name') {
                        $table->dropIndex(['search_name']);
                    }
                    $table->dropColumn($column);
                }
            }
        });
    }
};
