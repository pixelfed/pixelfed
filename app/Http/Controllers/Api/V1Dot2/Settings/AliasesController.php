<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Models\ProfileAlias;
use App\Models\ProfileMigration;
use App\Models\User;
use App\Services\AccountService;
use App\Services\WebfingerService;
use App\Util\Lexer\Nickname;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class AliasesController extends BaseSettingsController
{
    public const MAX_ALIASES = 3;

    public function index(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:read');

        return $this->json($this->format($user));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_unless($this->enabled(), 404);

        $this->validate($request, [
            'acct' => 'required|string|min:3|max:255',
        ]);

        $acct = ltrim(trim((string) $request->input('acct')), '@');
        $normalized = Nickname::normalizeProfileUrl($acct);

        if (! $normalized) {
            $this->reject('Enter the account as username@server.');
        }

        if (
            $normalized['domain'] === config('pixelfed.domain.app') &&
            strtolower($normalized['username']) === strtolower($user->username)
        ) {
            $this->reject('You cannot add your own account as an alias.');
        }

        $aliases = ProfileAlias::whereProfileId($user->profile_id);

        if ((clone $aliases)->count() >= self::MAX_ALIASES) {
            $this->reject('You can only add '.self::MAX_ALIASES.' account aliases.');
        }

        if ((clone $aliases)->where('acct', $acct)->exists()) {
            $this->reject('That account is already an alias.');
        }

        $lookup = WebfingerService::lookup($acct);
        $uri = WebfingerService::rawGet($acct);

        if (! $lookup || ! isset($lookup['url']) || ! $uri) {
            $this->reject('We could not find that account. Check the address and try again.');
        }

        $alias = new ProfileAlias;
        $alias->profile_id = $user->profile_id;
        $alias->acct = $acct;
        $alias->uri = $uri;
        $alias->save();

        Cache::forget('pf:activitypub:user-object:by-id:'.$user->profile_id);

        return $this->json($this->format($user));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        $alias = ProfileAlias::whereProfileId($user->profile_id)->findOrFail($id);

        $migrated = ProfileMigration::whereProfileId($user->profile_id)
            ->whereAcct($alias->acct)
            ->exists();

        if ($migrated) {
            $user->profile->update([
                'moved_to_profile_id' => null,
            ]);
        }

        $alias->delete();

        Cache::forget('pf:activitypub:user-object:by-id:'.$user->profile_id);
        AccountService::del($user->profile_id);

        return $this->json($this->format($user));
    }

    protected function format(User $user): array
    {
        return [
            'enabled' => $this->enabled(),
            'limit' => self::MAX_ALIASES,
            'aliases' => ProfileAlias::whereProfileId($user->profile_id)
                ->orderByDesc('id')
                ->get()
                ->map(fn (ProfileAlias $alias) => [
                    'id' => (string) $alias->id,
                    'acct' => $alias->acct,
                    'uri' => $alias->uri,
                    'created_at' => $alias->created_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    protected function enabled(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled');
    }

    protected function reject(string $message): never
    {
        throw ValidationException::withMessages(['acct' => $message]);
    }
}
