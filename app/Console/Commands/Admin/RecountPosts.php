<?php

namespace App\Console\Commands\Admin;

use App\Jobs\ProfilePipeline\RecountPostCounts;
use App\Models\Profile;
use Illuminate\Bus\Batch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

class RecountPosts extends Command
{
    protected $signature = 'admin:recount-posts
        {--size=1000 : Local accounts per job (1 to 5000)}
        {--from-id= : Start at this profile id}
        {--dry-run : Count drift without changing anything}
        {--force : Skip the confirmation prompt}
        {--status : Show progress of the last recount}';

    protected $description = 'Recount post counts for every local account on the recount queue';

    public function handle(): int
    {
        if ($this->option('status')) {
            return $this->showStatus();
        }

        $size = (int) $this->option('size');

        if ($size < 1 || $size > 5000) {
            $this->error('--size must be between 1 and 5000.');

            return 1;
        }

        $fromId = $this->option('from-id');

        if ($fromId !== null && ! ctype_digit((string) $fromId)) {
            $this->error('--from-id must be a profile id.');

            return 1;
        }

        $last = $this->lastBatch();

        if ($last && ! $last->finished() && ! $last->cancelled()) {
            $this->error('A recount is already running (batch '.$last->id.'). Wait for it to finish or cancel it in Horizon.');

            return 1;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! $this->option('force') && ! $this->confirm('Recount post counts for all local accounts?', true)) {
            $this->comment('Aborted.');

            return 0;
        }

        $jobs = [];
        $accounts = 0;

        Profile::query()
            ->whereNull('domain')
            ->when($fromId !== null, fn ($query) => $query->where('id', '>=', $fromId))
            ->select('id')
            ->chunkById($size, function ($chunk) use (&$jobs, &$accounts, $dryRun) {
                $jobs[] = new RecountPostCounts((int) $chunk->first()->id, (int) $chunk->last()->id, $dryRun);
                $accounts += $chunk->count();
            });

        if ($jobs === []) {
            $this->info('No local accounts to recount.');

            return 0;
        }

        $batch = Bus::batch($jobs)
            ->name($dryRun ? 'Recount posts (dry run)' : 'Recount posts')
            ->onQueue(RecountPostCounts::QUEUE)
            ->withOption('dry_run', $dryRun)
            ->allowFailures()
            ->dispatch();

        Cache::put(RecountPostCounts::LAST_BATCH_KEY, $batch->id, now()->addDays(RecountPostCounts::TOTALS_TTL_DAYS));

        $this->info('Queued '.count($jobs).' jobs covering '.number_format($accounts).' local accounts on the '.RecountPostCounts::QUEUE.' queue.');
        $this->line('Batch '.$batch->id.'. Follow it with admin:recount-posts --status or under Batches in Horizon.');

        return 0;
    }

    private function showStatus(): int
    {
        $batch = $this->lastBatch();

        if (! $batch) {
            $this->info('No recount has been queued in the last '.RecountPostCounts::TOTALS_TTL_DAYS.' days.');

            return 0;
        }

        $state = match (true) {
            $batch->cancelled() => 'cancelled',
            $batch->finished() => 'finished',
            default => 'running',
        };

        $totals = RecountPostCounts::totals($batch->id);
        $dryRun = (bool) ($batch->options['dry_run'] ?? false);

        $this->line($batch->name.': '.$state.' (batch '.$batch->id.')');
        $this->line('Jobs: '.$batch->processedJobs().' of '.$batch->totalJobs.' done ('.$batch->progress().'%), '.$batch->failedJobs.' failed');
        $this->line('Accounts checked: '.number_format($totals['scanned']));
        $this->line(($dryRun ? 'Counts that would change: ' : 'Counts fixed: ').number_format($totals['changed']));

        return 0;
    }

    private function lastBatch(): ?Batch
    {
        $id = Cache::get(RecountPostCounts::LAST_BATCH_KEY);

        return $id ? Bus::findBatch($id) : null;
    }
}
