<?php

namespace App\Console\Commands\Internal;

use App\Models\FailedJob;
use Illuminate\Console\Command;

class GarbageCollectorFailedJob extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'gc:failedjobs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete failed jobs over 1 month old';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        FailedJob::chunk(50, function ($jobs): void {
            foreach ($jobs as $job) {
                if ($job->failed_at->lt(now()->subHours(48))) {
                    $job->delete();
                }
            }
        });
    }
}
