<?php

namespace App\Jobs\AdminPipeline;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class RetryFailedJobs implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 1800;

    public $uniqueFor = 1800;

    public function __construct(public int $maxId, public ?string $queueFilter = null) {}

    public function uniqueId(): string
    {
        return $this->maxId.':'.($this->queueFilter ?? '*');
    }

    public function handle(): void
    {
        DB::table('failed_jobs')
            ->where('id', '<=', $this->maxId)
            ->when($this->queueFilter, fn ($query) => $query->where('queue', $this->queueFilter))
            ->whereNotNull('uuid')
            ->select(['id', 'uuid'])
            ->chunkById(200, function ($jobs) {
                Artisan::call('queue:retry', ['id' => $jobs->pluck('uuid')->all()]);
            });
    }
}
