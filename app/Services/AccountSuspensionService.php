<?php

namespace App\Services;

use App\Jobs\DeletePipeline\DeleteAccountPipeline;
use App\Jobs\ProfilePipeline\FederateActorUpdate;
use App\Jobs\ProfilePipeline\ProfileStatusCachePurge;
use App\Mail\AccountSuspended;
use App\Mail\SuspensionAppealDecided;
use App\Models\AccountSuspension;
use App\Models\AccountSuspensionAppeal;
use App\Models\Profile;
use App\Models\User;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\StaffService;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AccountSuspensionService
{
    public const STATUS = 'suspended';

    public const APPEAL_WAIT_DAYS = 30;

    public const DELETE_AFTER_DAYS = 30;

    public const MESSAGE_MAX = 1000;

    public const REASON_MAX = 1000;

    public const VIA_STAFF = 'staff';

    public const VIA_APPEAL = 'appeal';

    public const VIA_EXPIRED = 'expired';

    public const VIA_DELETED = 'deleted';

    /**
     * @param  array{note?: string|null, ends_at?: Carbon|null, appealable?: bool}  $options
     */
    public static function suspend(User $user, User $actor, ?string $reason = null, array $options = []): ?string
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

        $endsAt = $options['ends_at'] ?? null;

        if ($endsAt !== null && $endsAt->lte(now())) {
            return 'Pick an end date in the future.';
        }

        $reason = self::clean($reason);
        $note = self::clean($options['note'] ?? null);

        $user->status = self::STATUS;
        $user->save();
        $profile->status = self::STATUS;
        $profile->save();

        $suspension = AccountSuspension::query()->create([
            'user_id' => $user->id,
            'profile_id' => $profile->id,
            'actor_id' => $actor->id,
            'reason' => $reason,
            'staff_note' => $note,
            'appealable' => (bool) ($options['appealable'] ?? true),
            'ends_at' => $endsAt,
        ]);

        self::revokeTokens($user);
        self::refresh($user, $profile);

        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\Models\User::class')
            ->user($actor)
            ->action('admin.user.suspend')
            ->metadata(array_filter(['reason' => $reason, 'note' => $note, 'ends_at' => $endsAt?->toJSON()]))
            ->accessLevel('admin')
            ->save();

        self::email($user, new AccountSuspended($suspension));

        return null;
    }

    public static function unsuspend(User $user, ?User $actor, string $via = self::VIA_STAFF): ?string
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

        $suspension = self::active($user);

        if ($suspension) {
            $suspension->forceFill(['lifted_at' => now(), 'lifted_by' => $actor?->id, 'lifted_via' => $via])->save();

            $suspension->appeals()
                ->where('status', AccountSuspensionAppeal::OPEN)
                ->update(['status' => AccountSuspensionAppeal::CLOSED, 'handled_at' => now(), 'handled_by' => $actor?->id]);
            AdminOverviewService::forgetCounts();
        }

        if ($actor) {
            ModLogService::boot()
                ->objectUid($user->id)
                ->objectId($user->id)
                ->objectType('App\Models\User::class')
                ->user($actor)
                ->action('admin.user.unsuspend')
                ->accessLevel('admin')
                ->save();
        }

        return null;
    }

    /**
     * @param  array{reason?: string|null, note?: string|null, ends_at?: Carbon|null, appealable?: bool}  $changes
     */
    public static function revise(User $user, User $actor, array $changes): ?string
    {
        $suspension = $user->status === self::STATUS ? self::active($user) : null;

        if (! $suspension) {
            return 'This account is not suspended.';
        }

        $endsAt = array_key_exists('ends_at', $changes) ? $changes['ends_at'] : $suspension->ends_at;

        if ($endsAt !== null && $endsAt->lte(now())) {
            return 'Pick an end date in the future.';
        }

        $suspension->forceFill([
            'reason' => array_key_exists('reason', $changes) ? self::clean($changes['reason']) : $suspension->reason,
            'staff_note' => array_key_exists('note', $changes) ? self::clean($changes['note']) : $suspension->staff_note,
            'ends_at' => $endsAt,
            'appealable' => $changes['appealable'] ?? $suspension->appealable,
        ])->save();

        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\Models\User::class')
            ->user($actor)
            ->action('admin.user.suspension_update')
            ->metadata(array_filter(['ends_at' => $endsAt?->toJSON(), 'appealable' => $suspension->appealable]))
            ->accessLevel('admin')
            ->save();

        return null;
    }

    public static function active(User $user): ?AccountSuspension
    {
        return AccountSuspension::query()->whereNull('lifted_at')->where('user_id', $user->id)->latest('id')->first();
    }

    /**
     * @return array{can: bool, open: AccountSuspensionAppeal|null, last: AccountSuspensionAppeal|null, next_at: Carbon|null}
     */
    public static function appealState(AccountSuspension $suspension): array
    {
        $appeals = $suspension->appeals()->orderByDesc('id')->get();
        $open = $appeals->firstWhere('status', AccountSuspensionAppeal::OPEN);
        $last = $appeals->first();
        $nextAt = null;

        if (! $open && $last && $last->status === AccountSuspensionAppeal::DISMISSED && $last->handled_at) {
            $wait = $last->handled_at->copy()->addDays(self::APPEAL_WAIT_DAYS);
            $nextAt = $wait->isFuture() ? $wait : null;
        }

        return [
            'can' => $suspension->appealable && $suspension->lifted_at === null && ! $open && $nextAt === null,
            'open' => $open,
            'last' => $last,
            'next_at' => $nextAt,
        ];
    }

    public static function appeal(User $user, string $message): AccountSuspensionAppeal|string
    {
        $suspension = $user->status === self::STATUS ? self::active($user) : null;

        if (! $suspension) {
            return 'This account is not suspended.';
        }

        $state = self::appealState($suspension);

        if (! $suspension->appealable) {
            return 'Appeals are turned off for this suspension.';
        }

        if ($state['open']) {
            return 'Your appeal is still being looked at.';
        }

        if ($state['next_at']) {
            return 'You can appeal again after '.$state['next_at']->toFormattedDateString().'.';
        }

        $appeal = $suspension->appeals()->create([
            'user_id' => $user->id,
            'message' => mb_substr(trim($message), 0, self::MESSAGE_MAX),
            'status' => AccountSuspensionAppeal::OPEN,
        ]);

        AdminOverviewService::forgetCounts();

        return $appeal;
    }

    public static function decide(AccountSuspensionAppeal $appeal, string $action, User $actor): ?string
    {
        if ($appeal->status !== AccountSuspensionAppeal::OPEN) {
            return 'This appeal was already decided.';
        }

        $suspension = $appeal->suspension;
        $user = $appeal->user;

        if (! $suspension || ! $user) {
            return 'This account is gone.';
        }

        $approved = $action === 'approve';

        $appeal->forceFill([
            'status' => $approved ? AccountSuspensionAppeal::APPROVED : AccountSuspensionAppeal::DISMISSED,
            'handled_by' => $actor->id,
            'handled_at' => now(),
        ])->save();

        AdminOverviewService::forgetCounts();

        if ($approved) {
            self::unsuspend($user, $actor, self::VIA_APPEAL);
        }

        self::email($user, new SuspensionAppealDecided($appeal->fresh() ?? $appeal, $suspension->fresh() ?? $suspension));

        return null;
    }

    public static function liftExpired(int $limit = 500): int
    {
        $lifted = 0;

        AccountSuspension::query()
            ->with('user')
            ->whereNull('lifted_at')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->whereNull('deletion_requested_at')
            ->orderBy('ends_at')
            ->limit($limit)
            ->get()
            ->each(function (AccountSuspension $suspension) use (&$lifted) {
                if ($suspension->user && $suspension->user->status === self::STATUS) {
                    self::unsuspend($suspension->user, null, self::VIA_EXPIRED);
                    $lifted++;

                    return;
                }

                $suspension->forceFill(['lifted_at' => now(), 'lifted_via' => self::VIA_EXPIRED])->save();
            });

        return $lifted;
    }

    public static function requestDeletion(User $user): ?string
    {
        $suspension = $user->status === self::STATUS ? self::active($user) : null;

        if (! $suspension) {
            return 'This account is not suspended.';
        }

        if (! config('pixelfed.account_deletion') || $user->is_admin) {
            return 'Account deletion is not available on this server.';
        }

        $profile = $user->profile;
        $after = now()->addDays(self::DELETE_AFTER_DAYS);

        $user->status = 'delete';
        $user->delete_after = $after;
        $user->save();

        if ($profile) {
            $profile->status = 'delete';
            $profile->delete_after = $after;
            $profile->save();
            AccountService::del($profile->id);
        }

        $suspension->forceFill(['deletion_requested_at' => now()])->save();
        $suspension->appeals()
            ->where('status', AccountSuspensionAppeal::OPEN)
            ->update(['status' => AccountSuspensionAppeal::CLOSED, 'handled_at' => now()]);

        AdminOverviewService::forgetCounts();
        Cache::forget('profiles:private');
        self::revokeTokens($user);

        return null;
    }

    public static function startDueDeletions(int $limit = 100): int
    {
        $started = 0;

        AccountSuspension::query()
            ->with('user')
            ->whereNull('lifted_at')
            ->whereNotNull('deletion_requested_at')
            ->where('deletion_requested_at', '<=', now()->subDays(self::DELETE_AFTER_DAYS))
            ->orderBy('deletion_requested_at')
            ->limit($limit)
            ->get()
            ->each(function (AccountSuspension $suspension) use (&$started) {
                $suspension->forceFill(['lifted_at' => now(), 'lifted_via' => self::VIA_DELETED])->save();

                if ($suspension->user && $suspension->user->status === 'delete') {
                    DeleteAccountPipeline::dispatch($suspension->user)->onQueue('low');
                    $started++;
                }
            });

        return $started;
    }

    public static function revokeTokens(User $user): void
    {
        $tokenIds = DB::table('oauth_access_tokens')->where('user_id', $user->id)->pluck('id')->all();

        if ($tokenIds) {
            DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $tokenIds)->delete();
        }

        DB::table('oauth_access_tokens')->where('user_id', $user->id)->delete();
    }

    protected static function email(User $user, Mailable $mail): void
    {
        if (! $user->email_verified_at || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        Mail::to($user->email)->queue($mail);
    }

    protected static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, self::REASON_MAX);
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
