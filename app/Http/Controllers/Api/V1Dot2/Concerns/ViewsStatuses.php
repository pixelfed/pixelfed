<?php

namespace App\Http\Controllers\Api\V1Dot2\Concerns;

use App\Models\User;
use App\Services\FollowerService;
use App\Services\InstanceService;
use App\Services\StatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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

        $status = StatusService::get($id, false);

        if (! is_array($status) || ! isset($status['id'], $status['account']['id'], $status['visibility']) || ! empty($status['reblog'])) {
            return null;
        }

        $host = parse_url((string) ($status['account']['url'] ?? ''), PHP_URL_HOST);

        if ($host && in_array($host, InstanceService::getBannedDomains(), true)) {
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
}
