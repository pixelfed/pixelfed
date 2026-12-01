<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Instance;
use App\Models\Profile;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\StaffService;
use App\Services\StatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends AdminApiController
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->staff($request);

        $this->validate($request, [
            'q' => 'required|string|min:1|max:100',
        ]);

        $q = trim((string) $request->input('q'));
        $areas = StaffService::areas($user);

        return $this->json([
            'accounts' => in_array('users.view', $areas, true) ? $this->accounts($q) : [],
            'posts' => in_array('posts', $areas, true) ? $this->posts($q) : [],
            'servers' => in_array('servers', $areas, true) ? $this->servers($q) : [],
        ]);
    }

    protected function like(string $q): string
    {
        return addcslashes($q, '%_\\');
    }

    protected function accounts(string $q): array
    {
        $term = ltrim($q, '@');

        if ($term === '') {
            return [];
        }

        $like = $this->like($term);

        $profiles = Profile::query()
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', 'suspended'))
            ->where(fn ($query) => $query->where('username', 'like', $like.'%')->orWhere('username', 'like', '@'.$like.'%'))
            ->orderByRaw('case when domain is null then 0 else 1 end')
            ->orderBy('username')
            ->limit(6)
            ->get(['id', 'user_id']);

        return $profiles
            ->map(fn (Profile $profile) => ($account = AdminPresenter::account((int) $profile->id)) ? [
                'id' => (string) $account['id'],
                'user_id' => $profile->user_id ? (string) $profile->user_id : null,
                'acct' => $account['acct'],
                'display_name' => $account['display_name'] ?? '',
                'avatar' => $account['avatar'] ?? null,
                'local' => (bool) ($account['local'] ?? false),
                'url' => $account['url'] ?? null,
            ] : null)
            ->filter()
            ->values()
            ->all();
    }

    protected function posts(string $q): array
    {
        $id = null;

        if (ctype_digit($q)) {
            $id = $q;
        } elseif (preg_match('#/(?:p/[^/]+|i/web/post)/(\d+)#', $q, $match)) {
            $id = $match[1];
        }

        if (! $id) {
            return [];
        }

        $status = StatusService::get($id, false);

        if (! $status) {
            return [];
        }

        return [[
            'id' => (string) $status['id'],
            'acct' => $status['account']['acct'] ?? '',
            'text' => mb_substr(trim(strip_tags((string) ($status['content_text'] ?? $status['content'] ?? ''))), 0, 120),
            'preview' => $status['media_attachments'][0]['preview_url'] ?? null,
            'url' => $status['url'] ?? null,
        ]];
    }

    protected function servers(string $q): array
    {
        $like = $this->like(strtolower($q));

        return Instance::query()
            ->where('domain', 'like', '%'.$like.'%')
            ->orderByRaw('case when domain = ? then 0 else 1 end', [strtolower($q)])
            ->orderByDesc('user_count')
            ->limit(5)
            ->get(['id', 'domain', 'software', 'user_count'])
            ->map(fn (Instance $instance) => [
                'id' => (string) $instance->id,
                'domain' => $instance->domain,
                'software' => $instance->software,
                'user_count' => $instance->user_count,
            ])
            ->values()
            ->all();
    }
}
