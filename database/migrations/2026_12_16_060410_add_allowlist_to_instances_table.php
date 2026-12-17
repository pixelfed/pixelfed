<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('instances', 'allowlisted')) {
            Schema::table('instances', function (Blueprint $table) {
                $table->boolean('allowlisted')->default(false)->index();
            });
        }

        if (! Schema::hasColumn('instances', 'allow_subdomains')) {
            Schema::table('instances', function (Blueprint $table) {
                $table->boolean('allow_subdomains')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('instances', 'allow_subdomains')) {
            Schema::table('instances', function (Blueprint $table) {
                $table->dropColumn('allow_subdomains');
            });
        }

        if (Schema::hasColumn('instances', 'allowlisted')) {
            $indexed = Schema::hasIndex('instances', ['allowlisted']);

            Schema::table('instances', function (Blueprint $table) use ($indexed) {
                if ($indexed) {
                    $table->dropIndex(['allowlisted']);
                }
                $table->dropColumn('allowlisted');
            });
        }
    }
};
