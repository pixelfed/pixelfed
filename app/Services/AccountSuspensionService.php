<?php

namespace App\Services;

use App\Jobs\ProfilePipeline\FederateActorUpdate;
use App\Jobs\ProfilePipeline\ProfileStatusCachePurge;
use App\Models\Profile;
use App\Models\User;
use App\Services\Admin\StaffService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AccountSuspensionService
{
    public const STATUS = 'suspended';

    public static function suspend(User $user, User $actor, ?string $reason = null): ?string
    {
        if ($user->is_admin) {
            return 'Admins cannot be suspended.';
        }

        if (in_array($user->status, ['delete', 'deleted'], true)) {
            return 'This account is being deleted.';
        }

        if ($user->status === self::STATUS) {
            return null;
        }

        $profile = $user->profile;

        if (! $profile) {
            return 'This account has no profile.';
        }

        $user->status = self::STATUS;
        $user->save();
        $profile->status = self::STATUS;
        $profile->save();

        self::revokeTokens($user);
        self::refresh($user, $profile);

        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\Models\User::class')
            ->user($actor)
            ->action('admin.user.suspend')
            ->metadata(array_filter(['reason' => $reason]))
            ->accessLevel('admin')
            ->save();

        return null;
    }

    public static function unsuspend(User $user, User $actor): ?string
    {
        if ($user->status !== self::STATUS) {
            return null;
        }

        $profile = $user->profile;

        $user->status = null;
        $user->save();

        if ($profile) {
            $profile->status = null;
            $profile->save();
            self::refresh($user, $profile);
        }

        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\Models\User::class')
            ->user($actor)
            ->action('admin.user.unsuspend')
            ->accessLevel('admin')
            ->save();

        return null;
    }

    public static function revokeTokens(User $user): void
    {
        $tokenIds = DB::table('oauth_access_tokens')->where('user_id', $user->id)->pluck('id')->all();

        if ($tokenIds) {
            DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $tokenIds)->delete();
        }

        DB::table('oauth_access_tokens')->where('user_id', $user->id)->delete();
    }

    protected static function refresh(User $user, Profile $profile): void
    {
        $username = strtolower((string) $profile->username);

        AccountService::del($profile->id);
        StaffService::forget($user->id);
        Cache::forget('profiles:private');
        Cache::forget('pfc:cached-user:wt:'.$username);
        Cache::forget('pfc:cached-user:wot:'.$username);
        Cache::forget('pf:activitypub:user-object:by-id:'.$profile->id);
        PublicTimelineService::deleteByProfileId($profile->id);

        ProfileStatusCachePurge::dispatch($profile->id)->onQueue('low');
        FederateActorUpdate::dispatch($profile->id);
    }
}
