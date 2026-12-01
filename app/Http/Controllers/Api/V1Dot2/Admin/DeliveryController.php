<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Instance;
use App\Services\ConfigCacheService;
use App\Services\DeliveryHostService;
use App\Services\DeliveryMetricsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliveryController extends AdminApiController
{
    public const BACKOFF_OPTIONS = [21600, 86400, 259200];

    public const FAIL_AFTER_OPTIONS = [3, 7, 30];

    private const PER_PAGE = 25;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'delivery');

        $data = $request->validate([
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $page = (int) ($data['page'] ?? 1);

        $paused = $this->paused()
            ->orderByRaw('delivery_failed_at is not null')
            ->orderByRaw('delivery_next_after is null')
            ->orderBy('delivery_next_after')
            ->orderByDesc('delivery_failures')
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $paused->count() > self::PER_PAGE;
        $paused = $paused->take(self::PER_PAGE);
        $errors = DeliveryHostService::lastErrors($paused->pluck('domain')->all());
        $settings = DeliveryHostService::settings();

        return $this->json([
            'hour' => DeliveryMetricsService::hour(),
            'backlog' => DeliveryMetricsService::backlog(),
            'settings' => $this->presentSettings($settings),
            'paused' => $paused->map(fn (Instance $instance) => $this->present($instance, $errors, $settings))->values()->all(),
            'paused_total' => $this->paused()->count(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'delivery', true);

        $current = DeliveryHostService::settings();

        $data = $request->validate([
            'threshold' => 'required|integer|min:1|max:100',
            'max_backoff' => ['required', 'integer', Rule::in($this->backoffOptions($current))],
            'fail_after_days' => ['required', 'integer', Rule::in($this->failAfterOptions($current))],
        ]);

        ConfigCacheService::put(DeliveryHostService::THRESHOLD_KEY, (int) $data['threshold']);
        ConfigCacheService::put(DeliveryHostService::MAX_BACKOFF_KEY, (int) $data['max_backoff']);
        ConfigCacheService::put(DeliveryHostService::FAIL_AFTER_KEY, (int) $data['fail_after_days']);
        DeliveryHostService::forgetSettings();

        $after = DeliveryHostService::settings();

        $this->audit($actor, 'delivery.settings', null, null, [
            'before' => $current,
            'after' => $after,
        ]);

        return $this->json($this->presentSettings($after));
    }

    public function retry(Request $request, string $domain): JsonResponse
    {
        $actor = $this->staff($request, 'delivery', true);

        $instance = Instance::query()->where('domain', strtolower($domain))->firstOrFail();
        DeliveryHostService::reset($instance->domain);

        $this->audit($actor, 'delivery.retry', 'instance', (int) $instance->id, ['domain' => $instance->domain]);

        return $this->json(['domain' => $instance->domain, 'retried' => true]);
    }

    public function retryAll(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'delivery', true);

        $count = DeliveryHostService::resetPaused();

        $this->audit($actor, 'delivery.retry_paused', null, null, ['servers' => $count]);

        return $this->json(['retried' => $count]);
    }

    /**
     * @return Builder<Instance>
     */
    private function paused(): Builder
    {
        return Instance::query()
            ->where('banned', false)
            ->where(fn ($w) => $w->where('delivery_timeout', true)->orWhereNotNull('delivery_failed_at'));
    }

    /**
     * @param  array<string, array{error: string, at: int}>  $errors
     * @param  array{threshold: int, max_backoff: int, fail_after_days: int}  $settings
     * @return array<string, mixed>
     */
    private function present(Instance $instance, array $errors, array $settings): array
    {
        $state = DeliveryHostService::state($instance);
        $domain = strtolower($instance->domain);
        $givesUpAt = $instance->delivery_down_since && $state !== DeliveryHostService::STATE_FAILED
            ? $instance->delivery_down_since->copy()->addDays($settings['fail_after_days'])
            : null;

        return [
            'id' => (string) $instance->id,
            'domain' => $instance->domain,
            'state' => $state,
            'failures' => (int) $instance->delivery_failures,
            'last_error' => $errors[$domain]['error'] ?? null,
            'down_since' => $instance->delivery_down_since?->toIso8601String(),
            'next_attempt_at' => $state === DeliveryHostService::STATE_OPEN ? $instance->delivery_next_after?->toIso8601String() : null,
            'gives_up_at' => $givesUpAt?->toIso8601String(),
            'failed_at' => $instance->delivery_failed_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{threshold: int, max_backoff: int, fail_after_days: int}  $settings
     * @return array<string, mixed>
     */
    private function presentSettings(array $settings): array
    {
        return $settings + [
            'options' => [
                'max_backoff' => $this->backoffOptions($settings),
                'fail_after_days' => $this->failAfterOptions($settings),
            ],
        ];
    }

    /**
     * @param  array{threshold: int, max_backoff: int, fail_after_days: int}  $settings
     * @return array<int, int>
     */
    private function backoffOptions(array $settings): array
    {
        $options = array_unique([...self::BACKOFF_OPTIONS, (int) $settings['max_backoff']]);
        sort($options);

        return array_values($options);
    }

    /**
     * @param  array{threshold: int, max_backoff: int, fail_after_days: int}  $settings
     * @return array<int, int>
     */
    private function failAfterOptions(array $settings): array
    {
        $options = array_unique([...self::FAIL_AFTER_OPTIONS, (int) $settings['fail_after_days']]);
        sort($options);

        return array_values($options);
    }
}
