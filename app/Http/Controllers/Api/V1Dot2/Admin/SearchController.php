<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Instance;
use App\Models\Profile;
use App\Models\Status;
use App\Services\AccountService;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\StaffService;
use App\Services\RegistrationBlockService;
use App\Services\StatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class SearchController extends AdminApiController
{
    public const ID_LOOKUP = '/^(pid|sid):\s*(\d{1,20})$/i';

    public const HIDDEN_SCOPES = ['direct', 'draft'];

    public function index(Request $request): JsonResponse
    {
        $user = $this->staff($request);

        $this->validate($request, [
            'q' => 'required|string|min:1|max:100',
        ]);

        $q = trim((string) $request->input('q'));
        $areas = StaffService::areas($user);

        if (preg_match(self::ID_LOOKUP, $q, $match)) {
            $profile = strtolower($match[1]) === 'pid';

            return $this->json([
                'accounts' => $profile && in_array('users.view', $areas, true) ? $this->accountById($match[2]) : [],
                'posts' => ! $profile && in_array('posts', $areas, true) ? $this->postById($match[2]) : [],
                'servers' => [],
                'networks' => [],
            ]);
        }

        return $this->json([
            'accounts' => in_array('users.view', $areas, true) ? $this->accounts($q) : [],
            'posts' => in_array('posts', $areas, true) ? $this->posts($q) : [],
            'servers' => in_array('servers', $areas, true) ? $this->servers($q) : [],
            'networks' => in_array('users.view', $areas, true) ? $this->networks($q) : [],
        ]);
    }

    protected function fitsKey(string $id): bool
    {
        $id = ltrim($id, '0');

        return $id !== '' && (strlen($id) < 19 || (strlen($id) === 19 && strcmp($id, (string) PHP_INT_MAX) <= 0));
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
            ->get(['id', 'user_id', 'status']);

        return $profiles
            ->map(fn (Profile $profile) => $this->accountRow($profile))
            ->filter()
            ->values()
            ->all();
    }

    protected function accountById(string $id): array
    {
        if (! $this->fitsKey($id)) {
            return [];
        }

        $profile = Profile::query()->whereKey($id)->first(['id', 'user_id', 'status']);
        $row = $profile ? $this->accountRow($profile) : null;

        return $row ? [$row] : [];
    }

    protected function accountRow(Profile $profile): ?array
    {
        $account = AdminPresenter::account((int) $profile->id);

        if (! $account) {
            return null;
        }

        return [
            'id' => (string) $account['id'],
            'user_id' => $profile->user_id ? (string) $profile->user_id : null,
            'acct' => $account['acct'],
            'display_name' => $account['display_name'] ?? '',
            'emojis' => $account['emojis'] ?? [],
            'avatar' => $account['avatar'] ?? null,
            'local' => (bool) ($account['local'] ?? false),
            'url' => $account['url'] ?? null,
            'state' => $profile->status ?: null,
        ];
    }

    protected function posts(string $q): array
    {
        $id = null;

        if (ctype_digit($q)) {
            $id = $q;
        } elseif (preg_match('#/(?:p/[^/]+|i/web/post)/(\d+)#', $q, $match)) {
            $id = $match[1];
        }

        return $id ? $this->postById($id) : [];
    }

    protected function postById(string $id): array
    {
        if (! $this->fitsKey($id)) {
            return [];
        }

        $status = Status::query()
            ->whereKey($id)
            ->whereNotIn('scope', self::HIDDEN_SCOPES)
            ->first(['id', 'profile_id', 'caption', 'scope']);

        if (! $status) {
            return [];
        }

        $post = StatusService::get($status->id, false) ?? [];

        return [[
            'id' => (string) $status->id,
            'acct' => $post['account']['acct'] ?? (AccountService::get((int) $status->profile_id, true)['acct'] ?? ''),
            'text' => mb_substr(trim(strip_tags((string) ($post['content_text'] ?? $post['content'] ?? $status->caption ?? ''))), 0, 120),
            'emojis' => $post['emojis'] ?? [],
            'preview' => $post['media_attachments'][0]['preview_url'] ?? null,
            'url' => $post['url'] ?? null,
        ]];
    }

    protected function networks(string $q): array
    {
        $asn = preg_match('/^as\s*\d+$/i', $q) ? RegistrationBlockService::normalizeAsn($q) : null;

        if ($asn === null && mb_strlen($q) < 3) {
            return [];
        }

        try {
            $rows = DB::table('ip_asns')
                ->when(
                    $asn !== null,
                    fn ($w) => $w->where('asn', $asn),
                    fn ($w) => $w->where(fn ($s) => $s->where('org', 'like', $this->like($q).'%')->orWhere('name', 'like', $this->like($q).'%'))
                )
                ->limit(5)
                ->get(['asn', 'name', 'org']);
        } catch (Throwable) {
            $rows = collect();
        }

        if ($asn !== null && $rows->isEmpty() && DB::table('users')->where('signup_asn', $asn)->exists()) {
            $rows = collect([(object) ['asn' => $asn, 'name' => null, 'org' => null]]);
        }

        $counts = $rows->isEmpty() ? [] : DB::table('users')
            ->whereIn('signup_asn', $rows->pluck('asn')->all())
            ->selectRaw('signup_asn, count(*) as total')
            ->groupBy('signup_asn')
            ->pluck('total', 'signup_asn')
            ->all();

        return $rows
            ->map(fn ($row) => [
                'asn' => (int) $row->asn,
                'label' => $row->org ?: $row->name,
                'signups' => (int) ($counts[$row->asn] ?? 0),
            ])
            ->sortByDesc('signups')
            ->values()
            ->all();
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
