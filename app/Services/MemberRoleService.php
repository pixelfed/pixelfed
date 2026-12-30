<?php

namespace App\Services;

use App\Models\MemberRole;
use App\Models\ParentalControls;
use App\Models\User;
use App\Models\UserRoles;
use App\Services\Admin\StaffService;
use App\Util\Lexer\Extractor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class MemberRoleService
{
    public const CAPABILITIES = [
        'post' => ['can-post'],
        'stories' => ['can-use-stories'],
        'links' => ['can-post-links'],
        'public' => ['can-post-public'],
        'comment' => ['can-comment'],
        'like' => ['can-like', 'can-share'],
        'follow' => ['can-follow'],
        'dm' => ['can-direct-message'],
        'discover' => ['can-be-discovered'],
        'trending' => ['can-trend'],
    ];

    public const SLUGS = ['member', 'new', 'limited'];

    public const ASSIGNABLE = ['limited'];

    public const NEW_DAYS = 7;

    public const LINKS_MESSAGE = 'Links in posts are not available on your account yet.';

    public const PARENTAL = 'This account is managed by parental controls.';

    private const ROLES_KEY = 'pf:member-roles:v1';

    private const ASSIGNED_KEY = 'pf:member-roles:assigned:v1';

    public static function roles(): array
    {
        return Cache::remember(self::ROLES_KEY, 86400, function () {
            try {
                $rows = MemberRole::query()->get()->keyBy('slug');
            } catch (Throwable) {
                $rows = collect();
            }

            $out = [];

            foreach (self::SLUGS as $slug) {
                $row = $rows->get($slug);
                $out[$slug] = [
                    'name' => $row->name ?? ucfirst($slug),
                    'description' => $row->description ?? null,
                    'permissions' => self::sanitize($row ? (array) $row->permissions : array_keys(self::CAPABILITIES)),
                ];
            }

            return $out;
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::ROLES_KEY);
        Cache::forget(self::ASSIGNED_KEY);
    }

    public static function sanitize(array $permissions): array
    {
        return array_values(array_filter(array_keys(self::CAPABILITIES), fn ($key) => in_array($key, $permissions, true)));
    }

    public static function allows(string $slug, string $capability): bool
    {
        return in_array($capability, self::roles()[$slug]['permissions'] ?? [], true);
    }

    public static function capabilityFor(string $roleKey): ?string
    {
        foreach (self::CAPABILITIES as $capability => $keys) {
            if (in_array($roleKey, $keys, true)) {
                return $capability;
            }
        }

        return null;
    }

    public static function isNew(User $user): bool
    {
        return $user->created_at !== null
            && $user->created_at->gt(now()->subDays(self::NEW_DAYS))
            && (self::assigned()[(int) $user->id] ?? null) !== 'member';
    }

    public static function assignedSlug(User $user): ?string
    {
        if (! $user->has_roles) {
            return null;
        }

        $slug = self::assigned()[(int) $user->id] ?? null;

        return $slug && isset(self::roles()[$slug]) ? $slug : null;
    }

    public static function roleFor(User $user): string
    {
        if ($user->has_roles) {
            return self::assignedSlug($user) ?? 'parental';
        }

        return self::isNew($user) ? 'new' : 'member';
    }

    public static function denies(?User $user, string $roleKey): bool
    {
        if (! $user instanceof User || $user->is_admin) {
            return false;
        }

        $capability = self::capabilityFor($roleKey);

        if ($user->has_roles) {
            $slug = self::assignedSlug($user);

            if ($slug) {
                return $capability !== null && ! self::allows($slug, $capability) && ! StaffService::isStaff($user);
            }

            if (! in_array($roleKey, UserRoleService::roleKeys(), true)) {
                return false;
            }

            return ! UserRoleService::can($roleKey, $user->id);
        }

        if ($capability === null) {
            return false;
        }

        return ! self::allows(self::isNew($user) ? 'new' : 'member', $capability) && ! StaffService::isStaff($user);
    }

    public static function assigned(): array
    {
        return Cache::remember(self::ASSIGNED_KEY, 3600, function () {
            $out = [];

            UserRoles::query()
                ->whereNotNull('meta')
                ->get(['user_id', 'profile_id', 'meta', 'updated_at'])
                ->each(function (UserRoles $row) use (&$out) {
                    $slug = is_array($row->meta) ? ($row->meta['member_role'] ?? null) : null;

                    if ($slug === 'member' && $row->updated_at?->lt(now()->subDays(self::NEW_DAYS))) {
                        return;
                    }

                    if (is_string($slug)) {
                        $out[(int) $row->user_id] = $slug;
                    }
                });

            return $out;
        });
    }

    public static function madeMemberIds(): array
    {
        return array_keys(self::assigned(), 'member', true);
    }

    public static function assignedProfileIds(?string $capability = null): array
    {
        $users = self::assigned();

        if (! $users) {
            return [];
        }

        $userIds = array_keys(array_filter($users, fn ($slug) => $capability === null || ! self::allows($slug, $capability)));

        if (! $userIds) {
            return [];
        }

        return Cache::remember(self::ASSIGNED_KEY.':profiles:'.($capability ?? 'all'), 3600, function () use ($userIds) {
            return DB::table('users')->whereIn('id', $userIds)->whereNotNull('profile_id')->pluck('profile_id')->map(fn ($id) => (int) $id)->all();
        });
    }

    public static function forgetAssigned(): void
    {
        Cache::forget(self::ASSIGNED_KEY);
        Cache::forget(self::ASSIGNED_KEY.':profiles:all');

        foreach (array_keys(self::CAPABILITIES) as $capability) {
            Cache::forget(self::ASSIGNED_KEY.':profiles:'.$capability);
        }
    }

    public static function restricts(string $capability): bool
    {
        return ! self::allows('new', $capability) || ! self::allows('member', $capability) || self::assignedProfileIds($capability) !== [];
    }

    public static function searchable($query, string $column, string $exact): void
    {
        if (! self::restricts('discover')) {
            return;
        }

        $query->where(function ($w) use ($column, $exact) {
            $w->where('username', $exact)->orWhere(fn ($r) => self::excludeFrom($r, 'discover', $column));
        });
    }

    public static function excludeFrom($query, string $capability, string $column): void
    {
        $restricted = self::assignedProfileIds($capability);

        if ($restricted) {
            $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $restricted));
        }

        $newLacks = ! self::allows('new', $capability);
        $memberLacks = ! self::allows('member', $capability);

        if (! $newLacks && ! $memberLacks) {
            return;
        }

        $cutoff = now()->subDays(self::NEW_DAYS);
        $assigned = self::assignedProfileIds();

        $query->whereNotExists(function ($sub) use ($column, $cutoff, $newLacks, $memberLacks, $assigned) {
            $sub->selectRaw('1')
                ->from('profiles as member_role_profiles')
                ->whereColumn('member_role_profiles.id', $column)
                ->whereNull('member_role_profiles.domain')
                ->whereNotNull('member_role_profiles.user_id')
                ->when($assigned, fn ($q) => $q->whereNotIn('member_role_profiles.id', $assigned))
                ->when($newLacks && ! $memberLacks, fn ($q) => $q->where('member_role_profiles.created_at', '>', $cutoff))
                ->when($memberLacks && ! $newLacks, fn ($q) => $q->where('member_role_profiles.created_at', '<=', $cutoff));
        });
    }

    public static function hasLinks(?string $text): bool
    {
        if ($text === null || trim($text) === '') {
            return false;
        }

        return count(Extractor::create()->extractURLs(strip_tags($text))) > 0;
    }

    public static function clampVisibility(User $user, string $visibility): string
    {
        if (in_array($visibility, ['public', 'unlisted'], true) && self::denies($user, 'can-post-public')) {
            return 'private';
        }

        return $visibility;
    }

    public static function rolesMap(string $slug): array
    {
        $map = [];

        foreach (UserRoleService::roleKeys() as $key) {
            $map[$key] = ! in_array($key, ['account-force-private', 'account-ignore-follow-requests'], true);
        }

        foreach (self::CAPABILITIES as $capability => $keys) {
            foreach ($keys as $key) {
                $map[$key] = self::allows($slug, $capability);
            }
        }

        return $map;
    }

    public static function assign(User $user, ?string $slug, User $actor): ?string
    {
        if ($slug !== null && ! in_array($slug, self::ASSIGNABLE, true)) {
            return 'That role cannot be given to people.';
        }

        if (ParentalControls::query()->where('child_id', $user->id)->exists()) {
            return self::PARENTAL;
        }

        $row = UserRoles::query()->where('user_id', $user->id)->first();

        if ($row && ! (is_array($row->meta) && isset($row->meta['member_role']))) {
            return self::PARENTAL;
        }

        if ($slug === null) {
            if (! $user->has_roles) {
                return null;
            }

            $row?->delete();
            $user->has_roles = false;
            $user->save();
        } else {
            UserRoles::query()->updateOrCreate(['user_id' => $user->id], [
                'profile_id' => $user->profile_id,
                'roles' => self::rolesMap($slug),
                'meta' => [
                    'member_role' => $slug,
                    'set_by' => $actor->id,
                    'set_at' => now()->toJSON(),
                ],
            ]);
            $user->has_roles = true;
            $user->save();
        }

        self::forgetAssigned();

        return null;
    }

    public static function makeMember(User $user, User $actor): ?string
    {
        if (self::roleFor($user) !== 'new') {
            return 'Only new members can be made a member early.';
        }

        if (! $user->profile_id) {
            return 'This account has no profile.';
        }

        UserRoles::query()->updateOrCreate(['user_id' => $user->id], [
            'profile_id' => $user->profile_id,
            'roles' => self::rolesMap('member'),
            'meta' => [
                'member_role' => 'member',
                'set_by' => $actor->id,
                'set_at' => now()->toJSON(),
            ],
        ]);

        self::forgetAssigned();

        return null;
    }

    public static function counts(): array
    {
        $assigned = self::assigned();
        $limited = count(array_filter($assigned, fn ($slug) => $slug === 'limited'));
        $new = (int) DB::table('users')->whereNull('status')->where('has_roles', false)->where('created_at', '>', now()->subDays(self::NEW_DAYS))->whereNotIn('id', self::madeMemberIds())->count();
        $total = (int) DB::table('users')->whereNull('status')->count();

        return [
            'member' => max(0, $total - $new - $limited),
            'new' => $new,
            'limited' => $limited,
        ];
    }
}
