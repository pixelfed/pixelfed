<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\AdminPipeline\RetryFailedJobs;
use App\Models\FailedJob;
use App\Services\Admin\AdminOverviewService;
use App\Services\QueueMetricsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Throwable;

class QueuesController extends AdminApiController
{
    private const PER_PAGE = 25;

    private const SLOW_WAIT = 60;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'queues');

        $data = $request->validate([
            'page' => 'sometimes|integer|min:1|max:2000',
            'queue' => 'sometimes|nullable|string|max:64',
        ]);

        $page = (int) ($data['page'] ?? 1);
        $filter = isset($data['queue']) && $data['queue'] !== '' ? (string) $data['queue'] : null;

        $minutes = QueueMetricsService::minutes(60);
        $failedByQueue = Cache::remember('pf:admin:queues:failed-hour', 15, fn () => DB::table('failed_jobs')
            ->where('failed_at', '>=', now()->subHour())
            ->groupBy('queue')
            ->select(['queue', DB::raw('count(*) as total')])
            ->pluck('total', 'queue')
            ->map(fn ($total) => (int) $total)
            ->all());

        $failed = FailedJob::query()
            ->when($filter, fn ($query) => $query->where('queue', $filter))
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $failed->count() > self::PER_PAGE;
        $latest = $minutes[count($minutes) - 2] ?? null;
        $perMinute = $latest ? $latest['done'] : null;

        if (! $perMinute && ! array_sum(array_column($minutes, 'done'))) {
            $perMinute = $this->horizonPerMinute();
        }

        return $this->json([
            'series' => array_map(fn (array $minute) => [
                'at' => Carbon::createFromTimestamp($minute['at'])->toIso8601String(),
                'done' => $minute['done'],
                'failed' => $minute['failed'],
            ], $minutes),
            'per_minute' => $perMinute,
            'failed_hour' => array_sum($failedByQueue),
            'failed_total' => (int) Cache::remember('pf:admin:queues:failed-total', 15, fn () => DB::table('failed_jobs')->count()),
            'failed_queues' => $failedByQueue,
            'workers' => $this->workers(),
            'queues' => $this->queues($minutes, $failedByQueue),
            'failed' => [
                'data' => $failed->take(self::PER_PAGE)->map(fn (FailedJob $job) => $this->presentFailed($job))->values()->all(),
                'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'has_more' => $hasMore, 'queue' => $filter],
            ],
        ]);
    }

    public function retry(Request $request, string $uuid): JsonResponse
    {
        $actor = $this->staff($request, 'queues', true);

        $job = FailedJob::query()->where('uuid', $uuid)->firstOrFail();
        $name = $this->displayName($job);

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        $this->forgetCaches();
        $this->audit($actor, 'queues.retry', null, null, ['job' => $name, 'queue' => $job->queue]);

        return $this->json(['retried' => 1]);
    }

    public function retryAll(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'queues', true);

        $data = $request->validate([
            'queue' => 'sometimes|nullable|string|max:64',
        ]);

        $queue = isset($data['queue']) && $data['queue'] !== '' ? (string) $data['queue'] : null;
        $query = DB::table('failed_jobs')->when($queue, fn ($inner) => $inner->where('queue', $queue));
        $maxId = (int) $query->max('id');
        $count = (int) $query->count();

        if ($count === 0) {
            return $this->json(['retried' => 0, 'queued' => false]);
        }

        if ($count <= 50) {
            Artisan::call('queue:retry', ['id' => $query->whereNotNull('uuid')->pluck('uuid')->all()]);
            $queued = false;
        } else {
            RetryFailedJobs::dispatch($maxId, $queue)->onQueue('low');
            $queued = true;
        }

        $this->forgetCaches();
        $this->audit($actor, 'queues.retry_all', null, null, ['count' => $count, 'queue' => $queue]);

        return $this->json(['retried' => $count, 'queued' => $queued]);
    }

    public function clear(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'queues', true);

        $data = $request->validate([
            'queue' => 'sometimes|nullable|string|max:64',
        ]);

        $queue = isset($data['queue']) && $data['queue'] !== '' ? (string) $data['queue'] : null;
        $deleted = DB::table('failed_jobs')->when($queue, fn ($inner) => $inner->where('queue', $queue))->delete();

        if (! $queue) {
            try {
                Artisan::call('horizon:forget', ['--all' => true]);
            } catch (Throwable) {
            }
        }

        $this->forgetCaches();
        $this->audit($actor, 'queues.clear', null, null, ['count' => $deleted, 'queue' => $queue]);

        return $this->json(['deleted' => $deleted]);
    }

    private function forgetCaches(): void
    {
        Cache::forget('pf:admin:queues:failed-hour');
        Cache::forget('pf:admin:queues:failed-total');
        AdminOverviewService::forgetSections();
    }

    private function horizonPerMinute(): ?int
    {
        try {
            return app()->bound(MetricsRepository::class) ? (int) app(MetricsRepository::class)->jobsProcessedPerMinute() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function workers(): array
    {
        $out = ['horizon' => false, 'status' => 'unknown', 'processes' => 0, 'supervisors' => 0, 'paused' => 0];

        if (! app()->bound(MasterSupervisorRepository::class)) {
            return $out;
        }

        try {
            $masters = app(MasterSupervisorRepository::class)->all();
            $supervisors = app(SupervisorRepository::class)->all();
        } catch (Throwable) {
            return $out;
        }

        $out['horizon'] = true;

        if (! $masters) {
            $out['status'] = 'stopped';

            return $out;
        }

        $paused = 0;
        $processes = 0;

        foreach ($supervisors as $supervisor) {
            if (($supervisor->status ?? '') === 'paused') {
                $paused++;
            }

            foreach ((array) ($supervisor->processes ?? []) as $count) {
                $processes += (int) $count;
            }
        }

        $mastersPaused = collect($masters)->contains(fn ($master) => ($master->status ?? '') === 'paused');

        $out['status'] = $mastersPaused ? 'paused' : 'running';
        $out['processes'] = $processes;
        $out['supervisors'] = count($supervisors);
        $out['paused'] = $paused;

        return $out;
    }

    /**
     * @param  array<int, array{at: int, done: int, failed: int, queues: array<string, array{done: int, failed: int}>}>  $minutes
     * @param  array<string, int>  $failedByQueue
     * @return array<int, array<string, mixed>>
     */
    private function queues(array $minutes, array $failedByQueue): array
    {
        $rows = [];

        foreach ($this->workload() as $name => $load) {
            $rows[$name] = $load;
        }

        foreach ($this->configuredQueues() as $name) {
            $rows[$name] ??= ['length' => $this->length($name), 'wait' => null, 'processes' => null];
        }

        $recent = array_slice($minutes, -6, 5);
        $lastFive = array_slice($minutes, -5);
        $out = [];

        foreach ($rows as $name => $load) {
            $done = array_sum(array_map(fn (array $minute) => $minute['queues'][$name]['done'] ?? 0, $recent));
            $failedRecent = array_sum(array_map(fn (array $minute) => $minute['queues'][$name]['failed'] ?? 0, $lastFive));
            $doneRecent = array_sum(array_map(fn (array $minute) => $minute['queues'][$name]['done'] ?? 0, $lastFive));
            $wait = $load['wait'] === null ? null : (int) $load['wait'];

            $state = match (true) {
                $failedRecent > 0 && $doneRecent === 0 => 'failing',
                $wait !== null && $wait >= self::SLOW_WAIT => 'slow',
                default => 'ok',
            };

            $out[] = [
                'name' => $name,
                'waiting' => (int) $load['length'],
                'per_minute' => (int) round($done / max(1, count($recent))),
                'wait' => $wait,
                'processes' => $load['processes'] === null ? null : (int) $load['processes'],
                'failed_hour' => (int) ($failedByQueue[$name] ?? 0),
                'state' => $state,
            ];
        }

        usort($out, fn (array $a, array $b) => [$b['state'] !== 'ok', $b['waiting'], $a['name']] <=> [$a['state'] !== 'ok', $a['waiting'], $b['name']]);

        return $out;
    }

    /**
     * @return array<string, array{length: int, wait: int|null, processes: int|null}>
     */
    private function workload(): array
    {
        if (! app()->bound(WorkloadRepository::class)) {
            return [];
        }

        try {
            $workload = app(WorkloadRepository::class)->get();
        } catch (Throwable) {
            return [];
        }

        $out = [];

        foreach ((array) $workload as $entry) {
            $processes = isset($entry['processes']) ? (int) $entry['processes'] : null;

            if (! empty($entry['split_queues'])) {
                foreach ($entry['split_queues'] as $split) {
                    $out[(string) $split['name']] = ['length' => (int) $split['length'], 'wait' => (int) $split['wait'], 'processes' => $processes];
                }

                continue;
            }

            $out[(string) $entry['name']] = ['length' => (int) $entry['length'], 'wait' => (int) $entry['wait'], 'processes' => $processes];
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    private function configuredQueues(): array
    {
        $names = [];

        foreach ((array) config('horizon.defaults', []) as $supervisor) {
            foreach ((array) ($supervisor['queue'] ?? []) as $queue) {
                $names[] = (string) $queue;
            }
        }

        return array_values(array_unique(array_filter($names)));
    }

    private function length(string $queue): int
    {
        try {
            return (int) Queue::size($queue);
        } catch (Throwable) {
            return 0;
        }
    }

    private function displayName(FailedJob $job): string
    {
        $payload = json_decode((string) $job->payload, true);

        return is_array($payload) && isset($payload['displayName']) ? (string) $payload['displayName'] : 'Unknown job';
    }

    /**
     * @return array<string, mixed>
     */
    private function presentFailed(FailedJob $job): array
    {
        $payload = json_decode((string) $job->payload, true);
        $exception = (string) $job->exception;
        $lines = preg_split('/\R/', $exception) ?: [];
        $first = trim((string) ($lines[0] ?? ''));

        return [
            'id' => (string) ($job->uuid ?? $job->id),
            'uuid' => $job->uuid,
            'job' => $this->displayName($job),
            'queue' => QueueMetricsService::queueName((string) $job->queue),
            'error' => mb_substr($first !== '' ? $first : 'No error message', 0, 300),
            'trace' => mb_substr(implode("\n", array_slice($lines, 0, 30)), 0, 6000),
            'attempts' => is_array($payload) && isset($payload['attempts']) ? (int) $payload['attempts'] : null,
            'failed_at' => $job->failed_at->toIso8601String(),
        ];
    }
}
