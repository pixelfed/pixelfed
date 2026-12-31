<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Services\MemberRoleService;
use App\Services\SensitiveProfileService;
use App\Services\SnowflakeService;
use App\Services\StatusService;
use App\Services\UserFilterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TrendingController extends Controller
{
    public const LIMIT = 30;

    public const RANGES = ['daily' => 1, 'monthly' => 31, 'yearly' => 365];

    public const TTLS = [1 => 1500, 31 => 14400, 365 => 86400];

    public function text(Request $request): JsonResponse
    {
        abort_if(! config_cache('instance.discover.public') && ! $request->user(), 403);

        $this->validate($request, [
            'range' => 'nullable|string|in:daily,monthly,yearly',
        ]);

        $days = self::RANGES[(string) $request->input('range', 'yearly')] ?? 365;

        /** @var list<int|string> $ids */
        $ids = Cache::remember('api:discover:trending:text:v1:range:'.$days, self::TTLS[$days], function () use ($days): array {
            return DB::table('statuses')
                ->where('id', '>', SnowflakeService::byDate(Carbon::now()->subDays($days)))
                ->whereNull('uri')
                ->whereNull('deleted_at')
                ->whereNull('reblog_of_id')
                ->whereNull('in_reply_to_id')
                ->where('scope', 'public')
                ->where('type', 'text')
                ->where('is_nsfw', false)
                ->where(fn ($query) => MemberRoleService::excludeFrom($query, 'trending', 'statuses.profile_id'))
                ->orderByDesc('likes_count')
                ->limit(self::LIMIT)
                ->pluck('id')
                ->all();
        });

        $user = $request->user();
        $pid = (int) $user?->profile_id;
        $filtered = $pid ? UserFilterService::excluded($pid) : [];
        $out = [];

        foreach ($ids as $id) {
            $status = StatusService::get($id);

            if (! is_array($status) || ! isset($status['account']['id']) || in_array($status['account']['id'], $filtered) || SensitiveProfileService::has($status['account']['id']) || StatusService::behindPrivateAccount($status, $pid)) {
                continue;
            }

            $out[] = $status;
        }

        return response()->json($out, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
