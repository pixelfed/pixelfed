<?php

namespace App\Http\Controllers\Api\V1Dot2\Concerns;

use App\Models\User;
use App\Services\Federation\FederationPolicy;
use App\Services\FollowerService;
use App\Services\PublicContentService;
use App\Services\StatusArchiveService;
use App\Services\StatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait ViewsStatuses
{
    private function optionalViewer(Request $request): ?User
    {
        $user = $request->user() ?? Auth::guard('api')->user();

        if (! $user instanceof User || ! $user->profile_id || $user->status) {
            return null;
        }

        if ($user->token() && ! $user->tokenCan('read')) {
            abort(403, 'Missing required scope: read');
        }

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function viewableStatus(string $id, int $pid): ?array
    {
        if (! ctype_digit($id)) {
            return null;
        }

        $status = StatusService::get($id, false) ?? StatusArchiveService::forOwner($id, $pid);

        if (! is_array($status) || ! isset($status['id'], $status['account']['id'], $status['visibility']) || ! empty($status['reblog'])) {
            return null;
        }

        if ($status['visibility'] === 'archived') {
            return (int) $status['account']['id'] === $pid ? $status : null;
        }

        $host = parse_url((string) ($status['account']['url'] ?? ''), PHP_URL_HOST);

        if ($host && ! FederationPolicy::allows($host)) {
            return null;
        }

        if (! StatusService::canView($status, $pid)) {
            return null;
        }

        if (in_array($status['visibility'], ['public', 'unlisted'], true)) {
            return $status;
        }

        if ($status['visibility'] !== 'private') {
            return null;
        }

        $owner = (int) $status['account']['id'];

        return $owner === $pid || FollowerService::follows((string) $pid, (string) $owner) ? $status : null;
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<array<string, mixed>>
     */
    private function statuses(array $ids, ?int $viewerId): array
    {
        $out = [];

        foreach ($ids as $id) {
            $status = $viewerId === null
                ? PublicContentService::status($id)
                : StatusService::get($id, false, false, $viewerId);

            if (! is_array($status) || ! isset($status['id'], $status['account']['id'])) {
                continue;
            }

            $out[] = $status;
        }

        return $viewerId === null ? $out : $this->withViewerState($out, $viewerId);
    }

    /**
     * @param  list<array<string, mixed>>  $statuses
     * @return list<array<string, mixed>>
     */
    private function withViewerState(array $statuses, int $viewerId): array
    {
        if ($statuses === []) {
            return [];
        }

        $ids = array_map(fn (array $status): int => (int) $status['id'], $statuses);

        $liked = DB::table('likes')->where('profile_id', $viewerId)->whereIn('status_id', $ids)->pluck('status_id')->map(fn ($id): int => (int) $id)->all();
        $shared = DB::table('statuses')->where('profile_id', $viewerId)->whereIn('reblog_of_id', $ids)->whereNull('deleted_at')->pluck('reblog_of_id')->map(fn ($id): int => (int) $id)->all();
        $saved = DB::table('bookmarks')->where('profile_id', $viewerId)->whereIn('status_id', $ids)->pluck('status_id')->map(fn ($id): int => (int) $id)->all();

        return array_map(function (array $status) use ($liked, $shared, $saved): array {
            $id = (int) $status['id'];
            $status['favourited'] = in_array($id, $liked, true);
            $status['reblogged'] = in_array($id, $shared, true);
            $status['bookmarked'] = in_array($id, $saved, true);

            return $status;
        }, $statuses);
    }
}
