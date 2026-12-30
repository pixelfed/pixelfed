<?php

namespace App\Services\Admin;

use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StaffService
{
    public const AREAS = [
        'reports',
        'autospam',
        'appeals',
        'messages',
        'users.view',
        'users.act',
        'onboarding',
        'signups',
        'ip_data',
        'posts',
        'stories',
        'groups',
        'kits',
        'hashtags',
        'places',
        'discover',
        'emoji',
        'servers',
        'delivery',
        'directory',
        'pages',
        'newsroom',
        'apps',
        'queues',
    ];

    public const ADMIN_AREAS = [
        'settings',
        'roles',
        'diagnostics',
    ];

    private const CACHE_KEY = 'pf:services:staff:areas:';

    private const TTL = 3600;

    public static function areas(?User $user): array
    {
        if (! $user instanceof User || $user->status || $user->deleted_at) {
            return [];
        }

        if ($user->is_admin) {
            return array_merge(self::AREAS, self::ADMIN_AREAS);
        }

        return Cache::remember(self::CACHE_KEY.$user->id, self::TTL, function () use ($user) {
            $granted = DB::table('staff_roles')
                ->join('staff_role_user', 'staff_role_user.staff_role_id', '=', 'staff_roles.id')
                ->where('staff_role_user.user_id', $user->id)
                ->pluck('staff_roles.permissions')
                ->flatMap(fn ($json) => is_string($json) ? (json_decode($json, true) ?: []) : [])
                ->all();

            return self::sanitize($granted);
        });
    }

    public static function can(?User $user, string $area): bool
    {
        return in_array($area, self::areas($user), true);
    }

    public static function isStaff(?User $user): bool
    {
        return count(self::areas($user)) > 0;
    }

    public static function sanitize(array $areas): array
    {
        $areas = array_filter($areas, 'is_string');

        return array_values(array_filter(self::AREAS, fn (string $area) => in_array($area, $areas, true)));
    }

    public static function forget(int $userId): void
    {
        Cache::forget(self::CACHE_KEY.$userId);
    }

    public static function forgetRole(StaffRole $role): void
    {
        DB::table('staff_role_user')
            ->where('staff_role_id', $role->id)
            ->pluck('user_id')
            ->each(fn ($id) => self::forget((int) $id));
    }
}
