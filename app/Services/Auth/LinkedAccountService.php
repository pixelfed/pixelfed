<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\AccountService;
use App\Services\PendingLoginService;
use App\Services\UnreadCountService;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

final class LinkedAccountService
{
    public const string SESSION_KEY = 'auth.linked_accounts';

    public const string ADDING_KEY = 'auth.adding_account';

    public const int ADDING_TTL = 900;

    public const int MAX = 10;

    public const int UNREAD_LIMIT = 99;

    private const array BLOCKED_STATUSES = ['delete', 'deleted', 'suspend', 'suspended', 'disabled'];

    private const array CLEARED_ON_SWITCH = [
        'auth.password_confirmed_at',
        'sudoModeAttempts',
        'url.intended',
        PendingLoginService::SESSION_KEY,
        self::ADDING_KEY,
    ];

    /**
     * @return list<array{id: int, fp: string, remember: bool}>
     */
    public static function entries(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        $raw = $request->session()->get(self::SESSION_KEY, []);
        $out = [];
        $seen = [];

        foreach (is_array($raw) ? $raw : [] as $entry) {
            if (! is_array($entry) || ! is_numeric($entry['id'] ?? null) || ! is_string($entry['fp'] ?? null)) {
                continue;
            }

            $id = (int) $entry['id'];

            if (isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;
            $out[] = ['id' => $id, 'fp' => $entry['fp'], 'remember' => (bool) ($entry['remember'] ?? false)];
        }

        return $out;
    }

    public static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', 'linked:'.$user->id.':'.$user->getAuthPassword(), (string) config('app.key'));
    }

    public static function link(Request $request, User $user, bool $remember): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $entries = array_values(array_filter(self::entries($request), fn ($entry) => $entry['id'] !== (int) $user->id));
        array_unshift($entries, ['id' => (int) $user->id, 'fp' => self::fingerprint($user), 'remember' => $remember]);

        self::store($request, array_slice($entries, 0, self::MAX));
    }

    public static function ensureCurrent(Request $request, User $user): void
    {
        foreach (self::entries($request) as $entry) {
            if ($entry['id'] === (int) $user->id) {
                if (! hash_equals($entry['fp'], self::fingerprint($user))) {
                    self::link($request, $user, $entry['remember']);
                }

                return;
            }
        }

        $guard = Auth::guard('web');

        self::link($request, $user, $guard instanceof SessionGuard && $request->hasCookie($guard->getRecallerName()));
    }

    public static function atCapacity(Request $request, ?User $adding = null): bool
    {
        $ids = array_column(self::entries($request), 'id');

        if ($adding !== null && in_array((int) $adding->id, $ids, true)) {
            return false;
        }

        return count($ids) >= self::MAX;
    }

    public static function isLinked(Request $request, User $user): bool
    {
        return in_array((int) $user->id, array_column(self::entries($request), 'id'), true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function accounts(Request $request, User $current, bool $withUnread = true): array
    {
        self::ensureCurrent($request, $current);

        $entries = self::entries($request);
        $users = self::users(array_column($entries, 'id'));
        $out = [];
        $kept = [];

        foreach ($entries as $entry) {
            $user = $users[$entry['id']] ?? null;

            if ($user === null || ! self::switchable($user)) {
                continue;
            }

            $account = AccountService::get((int) $user->profile_id, true);

            if (! is_array($account) || ! isset($account['id'])) {
                continue;
            }

            $kept[] = $entry;
            $active = (int) $user->id === (int) $current->id;
            $expired = ! $active && ! hash_equals($entry['fp'], self::fingerprint($user));

            $out[] = [
                'id' => (string) $account['id'],
                'username' => $account['username'] ?? $user->username,
                'acct' => $account['acct'] ?? $user->username,
                'display_name' => $account['display_name'] ?? $user->name,
                'emojis' => $account['emojis'] ?? [],
                'avatar' => $account['avatar'] ?? null,
                'is_active' => $active,
                'needs_login' => $expired,
                'unread' => $withUnread && ! $active && ! $expired
                    ? UnreadCountService::notifications((int) $user->profile_id, self::UNREAD_LIMIT, true)
                    : null,
            ];
        }

        if (count($kept) !== count($entries)) {
            self::store($request, $kept);
        }

        return $out;
    }

    /**
     * @return array{ok: bool, reason: string|null, user: User|null}
     */
    public static function switchTo(Request $request, int $profileId): array
    {
        $current = $request->user();

        if ($current instanceof User) {
            self::ensureCurrent($request, $current);
        }

        $target = User::query()->where('profile_id', $profileId)->first();
        $entry = $target ? self::entry($request, $target) : null;

        if (! $target instanceof User || $entry === null) {
            return ['ok' => false, 'reason' => 'not_linked', 'user' => null];
        }

        if (! self::switchable($target)) {
            self::forget($request, (int) $target->id);

            return ['ok' => false, 'reason' => 'unavailable', 'user' => null];
        }

        if (! hash_equals($entry['fp'], self::fingerprint($target))) {
            return ['ok' => false, 'reason' => 'needs_login', 'user' => $target];
        }

        self::loginAs($request, $target, $entry['remember']);

        return ['ok' => true, 'reason' => null, 'user' => $target];
    }

    /**
     * @return array{logged_in: bool, active: User|null}
     */
    public static function remove(Request $request, int $profileId): array
    {
        $current = $request->user();
        $target = User::query()->where('profile_id', $profileId)->first();

        if ($target instanceof User) {
            self::forget($request, (int) $target->id);
        }

        if (! $current instanceof User || ! $target instanceof User || (int) $target->id !== (int) $current->id) {
            return ['logged_in' => $current instanceof User, 'active' => $current instanceof User ? $current : null];
        }

        $users = self::users(array_column(self::entries($request), 'id'));

        foreach (self::entries($request) as $entry) {
            $next = $users[$entry['id']] ?? null;

            if ($next !== null && self::switchable($next) && hash_equals($entry['fp'], self::fingerprint($next))) {
                self::loginAs($request, $next, $entry['remember']);

                return ['logged_in' => true, 'active' => $next];
            }
        }

        self::logoutAll($request);

        return ['logged_in' => false, 'active' => null];
    }

    public static function logoutAll(Request $request): void
    {
        $guard = Auth::guard('web');

        if ($guard instanceof StatefulGuard) {
            $guard->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    public static function startAdding(Request $request): void
    {
        $request->session()->put(self::ADDING_KEY, time());
    }

    public static function isAdding(Request $request): bool
    {
        if (! $request->hasSession() || ! Auth::guard('web')->check()) {
            return false;
        }

        $started = $request->session()->get(self::ADDING_KEY);

        return is_int($started) && time() - $started <= self::ADDING_TTL;
    }

    public static function stopAdding(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::ADDING_KEY);
        }
    }

    public static function switchable(User $user): bool
    {
        if (in_array($user->status, self::BLOCKED_STATUSES, true) || $user->deleted_at !== null || ! $user->profile_id) {
            return false;
        }

        return ! (config_cache('pixelfed.enforce_email_verification') && $user->email_verified_at === null);
    }

    private static function loginAs(Request $request, User $user, bool $remember): void
    {
        $guard = Auth::guard('web');

        foreach (self::CLEARED_ON_SWITCH as $key) {
            $request->session()->forget($key);
        }

        if (! $guard instanceof SessionGuard) {
            return;
        }

        $guard->login($user, $remember);

        if (! $remember) {
            Cookie::queue(Cookie::forget($guard->getRecallerName()));
        }

        $request->session()->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));

        $request->setUserResolver(fn () => $user);

        self::link($request, $user, $remember);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, User>
     */
    private static function users(array $ids): array
    {
        $users = [];

        foreach (User::query()->whereIn('id', $ids)->get() as $user) {
            if ($user instanceof User) {
                $users[(int) $user->id] = $user;
            }
        }

        return $users;
    }

    /**
     * @return array{id: int, fp: string, remember: bool}|null
     */
    private static function entry(Request $request, User $user): ?array
    {
        foreach (self::entries($request) as $entry) {
            if ($entry['id'] === (int) $user->id) {
                return $entry;
            }
        }

        return null;
    }

    private static function forget(Request $request, int $userId): void
    {
        self::store($request, array_values(array_filter(self::entries($request), fn ($entry) => $entry['id'] !== $userId)));
    }

    /**
     * @param  list<array{id: int, fp: string, remember: bool}>  $entries
     */
    private static function store(Request $request, array $entries): void
    {
        $request->session()->put(self::SESSION_KEY, $entries);
    }
}
