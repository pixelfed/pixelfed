<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\User;
use App\Services\AccountService;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\AdminPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Throwable;

class EmailChecksController extends AdminApiController
{
    public const PENDING_KEY = 'email:manual';

    public const IGNORED_KEY = 'email:manual-ignored';

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'users.act');

        [$pending, $ignored] = $this->ids();

        $users = User::query()
            ->whereIn('profile_id', array_values(array_diff($pending, $ignored)) ?: [0])
            ->whereNull('email_verified_at')
            ->whereNull('status')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return $this->json([
            'data' => $users->map(function (User $user) use ($actor) {
                $account = AccountService::get((int) $user->profile_id, true);

                return [
                    'id' => (string) $user->id,
                    'profile_id' => (string) $user->profile_id,
                    'username' => (string) $user->username,
                    'avatar' => is_array($account) ? ($account['avatar'] ?? null) : null,
                    'email' => $actor->is_admin ? $user->email : AdminPresenter::maskEmail($user->email),
                    'posts' => is_array($account) ? (int) ($account['statuses_count'] ?? 0) : 0,
                    'created_at' => $user->created_at?->toIso8601String(),
                ];
            })->values()->all(),
            'ignored' => User::query()->whereIn('profile_id', $ignored ?: [0])->whereNull('email_verified_at')->whereNull('status')->count(),
        ]);
    }

    public function verify(Request $request, $profileId): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $user = User::query()->where('profile_id', (int) $profileId)->firstOrFail();

        if (! $user->email_verified_at) {
            $user->email_verified_at = now();
            $user->save();
        }

        $this->forget((string) $profileId, true);
        $this->audit($actor, 'user.verify_email', 'user', (int) $user->id, ['username' => $user->username, 'source' => 'email_check']);

        return $this->json(['verified' => true]);
    }

    public function ignore(Request $request, $profileId): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $user = User::query()->where('profile_id', (int) $profileId)->firstOrFail();

        try {
            Redis::connection()->sadd(self::IGNORED_KEY, (string) $profileId);
        } catch (Throwable) {
            abort(503, 'Redis is not reachable right now.');
        }

        AdminOverviewService::forgetCounts();
        $this->audit($actor, 'user.email_check_ignore', 'user', (int) $user->id, ['username' => $user->username]);

        return $this->json(['ignored' => true]);
    }

    public function restoreIgnored(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        try {
            Redis::connection()->del(self::IGNORED_KEY);
        } catch (Throwable) {
            abort(503, 'Redis is not reachable right now.');
        }

        AdminOverviewService::forgetCounts();
        $this->audit($actor, 'user.email_check_restore');

        return $this->json(['restored' => true]);
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private function ids(): array
    {
        try {
            $redis = Redis::connection();

            return [
                array_map('strval', (array) $redis->smembers(self::PENDING_KEY)),
                array_map('strval', (array) $redis->smembers(self::IGNORED_KEY)),
            ];
        } catch (Throwable) {
            return [[], []];
        }
    }

    private function forget(string $profileId, bool $both): void
    {
        try {
            $redis = Redis::connection();
            $redis->srem(self::PENDING_KEY, $profileId);

            if ($both) {
                $redis->srem(self::IGNORED_KEY, $profileId);
            }
        } catch (Throwable) {
        }

        AdminOverviewService::forgetCounts();
    }
}
