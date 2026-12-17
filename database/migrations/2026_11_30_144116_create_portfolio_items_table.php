<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('portfolio_items')) {
            Schema::create('portfolio_items', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('portfolio_id');
                $table->unsignedBigInteger('status_id')->index();
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
                $table->unique(['portfolio_id', 'status_id']);
                $table->index(['portfolio_id', 'position']);
            });
        }

        DB::table('portfolios')
            ->whereNotNull('metadata')
            ->orderBy('id')
            ->chunkById(200, function ($portfolios) {
                foreach ($portfolios as $portfolio) {
                    $metadata = json_decode((string) $portfolio->metadata, true);
                    $posts = is_array($metadata) && isset($metadata['posts']) && is_array($metadata['posts'])
                        ? array_values(array_unique(array_map('strval', $metadata['posts'])))
                        : [];

                    if (! $posts || DB::table('portfolio_items')->where('portfolio_id', $portfolio->id)->exists()) {
                        continue;
                    }

                    if (($metadata['feed_order'] ?? null) === 'recent') {
                        $posts = array_reverse($posts);
                    }

                    $now = now();
                    $rows = [];
                    foreach ($posts as $position => $statusId) {
                        if (! ctype_digit($statusId)) {
                            continue;
                        }
                        $rows[] = [
                            'portfolio_id' => $portfolio->id,
                            'status_id' => $statusId,
                            'position' => $position,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if ($rows) {
                        DB::table('portfolio_items')->insertOrIgnore($rows);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_items');
    }
};
