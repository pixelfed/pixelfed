<?php

namespace App\Services\Admin;

use App\Jobs\DeletePipeline\DeleteAccountPipeline;
use App\Jobs\DeletePipeline\DeleteRemoteProfilePipeline;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Jobs\StatusPipeline\StatusDelete;
use App\Jobs\StoryPipeline\StoryDelete;
use App\Models\AccountInterstitial;
use App\Models\DmMessage;
use App\Models\ModeratedProfile;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\RemoteReport;
use App\Models\Report;
use App\Models\Status;
use App\Models\StatusArchived;
use App\Models\Story;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CircleService;
use App\Services\ModLogService;
use App\Services\NetworkTimelineService;
use App\Services\NotificationService;
use App\Services\PublicTimelineService;
use App\Services\RegistrationBlockService;
use App\Services\StatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ModerationService
{
    public const STATUS_TYPES = ['App\Status', Status::class];

    public const PROFILE_TYPES = ['App\Profile', Profile::class];

    public const STORY_TYPES = ['App\Story', Story::class];

    public const REMOTE_ACTIONS = [
        'mark-read',
        'cw-posts',
        'unlist-posts',
        'delete-posts',
        'private-posts',
        'mark-all-read-by-domain',
        'mark-all-read-by-username',
        'cw-all-posts',
        'private-all-posts',
        'unlist-all-posts',
    ];

    public const SPAM_ACTIONS = [
        'mark-read',
        'mark-not-spam',
        'mark-all-read',
        'mark-all-not-spam',
        'delete-profile',
    ];

    public static function statusAction(Report $report, string $action, User $actor): bool
    {
        switch ($action) {
            case 'ignore':
                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'nsfw':
                $status = Status::find($report->object_id);

                if (! $status) {
                    return true;
                }

                abort_if($status->profile->user && $status->profile->user->is_admin, 400, 'Cannot moderate an admin account post.');
                self::markSensitive($status, true, $actor);

                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'nsfw' => true,
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'private':
                $status = Status::find($report->object_id);

                if (! $status) {
                    return true;
                }

                abort_if($status->profile->user && $status->profile->user->is_admin, 400, 'Cannot moderate an admin account post.');

                $status->scope = 'private';
                $status->visibility = 'private';
                $status->save();
                StatusService::del($status->id);
                PublicTimelineService::rem($status->id);

                ModLogService::boot()
                    ->objectUid($status->profile->user_id)
                    ->objectId($status->id)
                    ->objectType('App\Status::class')
                    ->user($actor)
                    ->action('admin.status.moderate')
                    ->metadata([
                        'action' => 'private',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();

                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'unlist':
                $status = Status::find($report->object_id);

                if (! $status) {
                    return true;
                }

                abort_if($status->profile->user && $status->profile->user->is_admin, 400, 'Cannot moderate an admin account post.');

                self::unlistStatus($status, $actor);

                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'delete':
                $status = Status::find($report->object_id);

                if (! $status) {
                    return true;
                }

                $profile = $status->profile;

                abort_if($profile->user && $profile->user->is_admin, 400, 'Cannot delete an admin account post.');

                self::deleteStatus($status);

                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);

                return true;
        }

        return false;
    }

    public static function unlistStatus(Status $status, User $actor): bool
    {
        $changed = $status->scope === 'public';

        if ($changed) {
            $status->scope = 'unlisted';
            $status->visibility = 'unlisted';
            $status->save();
            StatusService::del($status->id);
            PublicTimelineService::rem($status->id);
            NetworkTimelineService::rem($status->id);
        }

        ModLogService::boot()
            ->objectUid($status->profile?->user_id)
            ->objectId($status->id)
            ->objectType('App\Status::class')
            ->user($actor)
            ->action('admin.status.moderate')
            ->metadata([
                'action' => 'unlist',
                'message' => 'Success!',
            ])
            ->accessLevel('admin')
            ->save();

        return $changed;
    }

    public static function markSensitive(Status $status, bool $sensitive, User $actor): void
    {
        $status->is_nsfw = $sensitive;
        $status->save();
        StatusService::del($status->id);

        ModLogService::boot()
            ->objectUid($status->profile?->user_id)
            ->objectId($status->id)
            ->objectType('App\Status::class')
            ->user($actor)
            ->action('admin.status.moderate')
            ->metadata([
                'action' => $sensitive ? 'cw' : 'remcw',
                'message' => 'Success!',
            ])
            ->accessLevel('admin')
            ->save();
    }

    public static function deleteStatus(Status $status): void
    {
        $profile = $status->profile;

        StatusService::del($status->id);

        if ($profile && $profile->user_id != null && $profile->domain == null) {
            PublicTimelineService::del($status->id);
            StatusDelete::dispatch($status)->onQueue('high');
        } else {
            NetworkTimelineService::del($status->id);
            RemoteStatusDelete::dispatch($status)->onQueue('high');
        }
    }

    public static function profileAction(Report $report, string $action, User $actor): bool
    {
        switch ($action) {
            case 'ignore':
                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'nsfw':
                $profile = self::resolveReportedProfile($report);

                if (! $profile) {
                    return false;
                }

                abort_if($profile->user && $profile->user->is_admin, 400, 'Cannot moderate an admin account.');

                $profile->cw = true;
                $profile->save();

                if ($profile->remote_url) {
                    ModeratedProfile::updateOrCreate([
                        'profile_url' => $profile->remote_url,
                        'profile_id' => $profile->id,
                    ], [
                        'is_nsfw' => true,
                        'domain' => $profile->domain,
                    ]);
                }

                foreach (Status::whereProfileId($profile->id)->cursor() as $status) {
                    $status->is_nsfw = true;
                    $status->save();
                    StatusService::del($status->id);
                    PublicTimelineService::rem($status->id);
                }

                ModLogService::boot()
                    ->objectUid($profile->id)
                    ->objectId($profile->id)
                    ->objectType('App\Models\Profile::class')
                    ->user($actor)
                    ->action('admin.user.moderate')
                    ->metadata([
                        'action' => 'cw',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();

                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'nsfw' => true,
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'unlist':
                $profile = self::resolveReportedProfile($report);

                if (! $profile) {
                    return false;
                }

                abort_if($profile->user && $profile->user->is_admin, 400, 'Cannot moderate an admin account.');

                $profile->unlisted = true;
                $profile->save();

                if ($profile->remote_url) {
                    ModeratedProfile::updateOrCreate([
                        'profile_url' => $profile->remote_url,
                        'profile_id' => $profile->id,
                    ], [
                        'is_unlisted' => true,
                        'domain' => $profile->domain,
                    ]);
                }

                foreach (Status::whereProfileId($profile->id)->whereScope('public')->cursor() as $status) {
                    $status->scope = 'unlisted';
                    $status->visibility = 'unlisted';
                    $status->save();
                    StatusService::del($status->id);
                    PublicTimelineService::rem($status->id);
                }

                ModLogService::boot()
                    ->objectUid($profile->id)
                    ->objectId($profile->id)
                    ->objectType('App\Models\Profile::class')
                    ->user($actor)
                    ->action('admin.user.moderate')
                    ->metadata([
                        'action' => 'unlisted',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();

                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'private':
                $profile = self::resolveReportedProfile($report);

                if (! $profile) {
                    return false;
                }

                abort_if($profile->user && $profile->user->is_admin, 400, 'Cannot moderate an admin account.');

                $profile->unlisted = true;
                $profile->save();

                if ($profile->remote_url) {
                    ModeratedProfile::updateOrCreate([
                        'profile_url' => $profile->remote_url,
                        'profile_id' => $profile->id,
                    ], [
                        'is_unlisted' => true,
                        'domain' => $profile->domain,
                    ]);
                }

                foreach (Status::whereProfileId($profile->id)->whereIn('scope', ['public', 'unlisted', CircleService::PUBLIC_SCOPE])->cursor() as $status) {
                    if ($status->scope === CircleService::PUBLIC_SCOPE) {
                        $status->scope = CircleService::SCOPE;
                    } else {
                        $status->scope = 'private';
                        $status->visibility = 'private';
                    }

                    $status->save();
                    StatusService::del($status->id);
                    PublicTimelineService::rem($status->id);
                }

                StatusArchived::whereProfileId($profile->id)->update(['original_scope' => 'private']);

                ModLogService::boot()
                    ->objectUid($profile->id)
                    ->objectId($profile->id)
                    ->objectType('App\Models\Profile::class')
                    ->user($actor)
                    ->action('admin.user.moderate')
                    ->metadata([
                        'action' => 'private',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();

                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'delete':
                if (config('pixelfed.account_deletion') == false) {
                    abort(404);
                }

                $profile = self::resolveReportedProfile($report);

                if (! $profile) {
                    return false;
                }

                self::deleteProfile($report, $profile, $actor);

                return true;
        }

        return false;
    }

    public static function storyAction(Report $report, string $action, User $actor): bool
    {
        switch ($action) {
            case 'ignore':
                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);

                return true;

            case 'delete':
                $profile = Profile::find($report->reported_profile_id);
                $story = Story::whereProfileId($profile->id)->find($report->object_id);

                abort_if(! $story, 400, 'Invalid or missing story');

                $story->active = false;
                $story->save();

                ModLogService::boot()
                    ->objectUid($profile->id)
                    ->objectId($report->object_id)
                    ->objectType('App\Models\Story::class')
                    ->user($actor)
                    ->action('admin.user.moderate')
                    ->metadata([
                        'action' => 'delete',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();

                Report::whereObjectId($report->object_id)
                    ->whereObjectType($report->object_type)
                    ->update([
                        'admin_seen' => now(),
                    ]);
                StoryDelete::dispatch($story)->onQueue('story');

                return true;

            case 'delete-all':
                $profile = Profile::find($report->reported_profile_id);
                $stories = Story::whereProfileId($profile->id)->whereActive(true)->get();

                abort_if(! $stories || ! $stories->count(), 400, 'Invalid or missing stories');

                ModLogService::boot()
                    ->objectUid($profile->id)
                    ->objectId($report->object_id)
                    ->objectType('App\Models\Story::class')
                    ->user($actor)
                    ->action('admin.user.moderate')
                    ->metadata([
                        'action' => 'delete-all',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();

                Report::where('reported_profile_id', $profile->id)
                    ->whereIn('object_type', ['App\Story', Story::class])
                    ->whereNull('admin_seen')
                    ->update([
                        'admin_seen' => now(),
                    ]);
                $stories->each(function ($story) {
                    StoryDelete::dispatch($story)->onQueue('story');
                });

                return true;
        }

        return false;
    }

    public static function resolveReportedProfile(Report $report): ?Profile
    {
        if (in_array($report->object_type, ['App\Profile', Profile::class])) {
            return Profile::find($report->object_id);
        }

        if (in_array($report->object_type, ['App\Status', Status::class])) {
            $status = Status::find($report->object_id);

            return $status ? Profile::find($status->profile_id) : Profile::find($report->reported_profile_id);
        }

        return $report->reported_profile_id ? Profile::find($report->reported_profile_id) : null;
    }

    public static function deleteProfile(Report $report, Profile $profile, User $actor): void
    {
        abort_if($profile->user && $profile->user->is_admin, 400, 'Cannot delete an admin account.');

        $ts = now()->addMonth();

        if ($profile->remote_url) {
            ModeratedProfile::updateOrCreate([
                'profile_url' => $profile->remote_url,
                'profile_id' => $profile->id,
            ], [
                'is_banned' => true,
                'domain' => $profile->domain,
            ]);
        }

        if ($profile->user_id) {
            $user = $profile->user;
            abort_if($user->is_admin, 403, 'You cannot delete admin accounts.');
            $user->status = 'delete';
            $user->delete_after = $ts;
            $user->save();
        }

        $profile->status = 'delete';
        $profile->delete_after = $ts;
        $profile->save();

        ModLogService::boot()
            ->objectUid($profile->id)
            ->objectId($profile->id)
            ->objectType('App\Models\Profile::class')
            ->user($actor)
            ->action('admin.user.delete')
            ->accessLevel('admin')
            ->save();

        Report::whereObjectId($report->object_id)
            ->whereObjectType($report->object_type)
            ->update([
                'admin_seen' => now(),
            ]);

        if ($profile->user_id) {
            DB::table('oauth_access_tokens')->whereUserId($user->id)->delete();
            DB::table('oauth_auth_codes')->whereUserId($user->id)->delete();
            $user->email = $user->id;
            $user->password = '';
            $user->status = 'delete';
            $user->save();
            $profile->status = 'delete';
            $profile->delete_after = now()->addMonth();
            $profile->save();
            AccountService::del($profile->id);
            DeleteAccountPipeline::dispatch($user)->onQueue('high');
        } else {
            $profile->status = 'delete';
            $profile->delete_after = now()->addMonth();
            $profile->save();
            AccountService::del($profile->id);
            DeleteRemoteProfilePipeline::dispatch($profile)->onQueue('high');
        }
    }

    public static function blockAndDeleteError(?User $user, ?Profile $profile = null): ?string
    {
        if (! $user || ($profile && $profile->domain !== null)) {
            return 'Only local accounts can be blocked and deleted.';
        }

        if ($user->is_admin) {
            return 'You cannot delete admin accounts.';
        }

        if (in_array($user->status, ['delete', 'deleted'], true)) {
            return 'This account is already being deleted.';
        }

        if (RegistrationBlockService::signupIp($user) === null) {
            return 'No signup IP was recorded for this account. Use Delete Account instead.';
        }

        return null;
    }

    public static function blockAndDeleteReported(Report $report, User $actor, bool $blockUsername): array
    {
        if (! config('pixelfed.account_deletion')) {
            return ['error' => 'Account deletion is disabled on this server.'];
        }

        $profile = self::resolveReportedProfile($report);
        $user = $profile?->user_id ? $profile->user : null;

        if ($error = self::blockAndDeleteError($user, $profile)) {
            return ['error' => $error];
        }

        $result = RegistrationBlockService::blockAccount($user, $blockUsername, $actor->id);
        self::logBlockAndDelete($actor, $user, $result, $blockUsername);
        self::deleteProfile($report, $profile, $actor);

        return $result;
    }

    public static function logBlockAndDelete(User $actor, User $user, array $result, bool $blockUsername): void
    {
        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\Models\User::class')
            ->user($actor)
            ->action('admin.user.registration_block')
            ->metadata([
                'action' => $blockUsername ? 'block_username_ip_delete' : 'block_ip_delete',
                'ip' => $result['ip'],
                'username' => $result['username'],
                'blocked' => $result['blocked'],
            ])
            ->accessLevel('admin')
            ->save();
    }

    public static function closeByReporter(Report $report, User $actor): int
    {
        $closed = Report::where('profile_id', $report->profile_id)
            ->whereNull('admin_seen')
            ->update(['admin_seen' => now()]);

        if ($closed && $report->user_id) {
            ModLogService::boot()
                ->objectUid($report->user_id)
                ->objectId($report->user_id)
                ->objectType('App\Models\User::class')
                ->user($actor)
                ->action('admin.report.close_by_reporter')
                ->metadata(['closed' => $closed])
                ->accessLevel('admin')
                ->save();
        }

        return $closed;
    }

    public static function invalidReports(): Builder
    {
        $accountGone = function (string $column) {
            return function ($q) use ($column) {
                $q->whereNotExists(function ($p) use ($column) {
                    $p->selectRaw('1')
                        ->from('profiles')
                        ->whereColumn('profiles.id', $column)
                        ->whereNull('profiles.deleted_at')
                        ->where(function ($s) {
                            $s->whereNull('profiles.status')
                                ->orWhereNotIn('profiles.status', ['delete', 'deleted', 'suspended']);
                        });
                })
                    ->orWhereExists(function ($m) use ($column) {
                        $m->selectRaw('1')
                            ->from('moderated_profiles')
                            ->whereColumn('moderated_profiles.profile_id', $column)
                            ->where('moderated_profiles.is_banned', true);
                    })
                    ->orWhereExists(function ($i) use ($column) {
                        $i->selectRaw('1')
                            ->from('profiles')
                            ->join('instances', 'instances.domain', '=', 'profiles.domain')
                            ->whereColumn('profiles.id', $column)
                            ->where('instances.banned', true);
                    });
            };
        };

        $objectGone = function (string $table, bool $softDeletes) {
            return function ($q) use ($table, $softDeletes) {
                $q->whereNotExists(function ($o) use ($table, $softDeletes) {
                    $o->selectRaw('1')
                        ->from($table)
                        ->whereColumn("{$table}.id", 'reports.object_id')
                        ->when($softDeletes, fn ($w) => $w->whereNull("{$table}.deleted_at"));
                });
            };
        };

        return Report::query()
            ->whereNull('admin_seen')
            ->where(function ($q) use ($accountGone, $objectGone) {
                $q->where(function ($w) use ($accountGone) {
                    $w->whereNotNull('reported_profile_id')->where($accountGone('reports.reported_profile_id'));
                })
                    ->orWhere(function ($w) use ($accountGone) {
                        $w->whereIn('object_type', [Profile::class, 'App\Profile'])->where($accountGone('reports.object_id'));
                    })
                    ->orWhere(function ($w) use ($objectGone) {
                        $w->whereIn('object_type', [Status::class, 'App\Status'])->where($objectGone('statuses', true));
                    })
                    ->orWhere(function ($w) use ($objectGone) {
                        $w->whereIn('object_type', [Story::class, 'App\Story'])->where($objectGone('stories', false));
                    })
                    ->orWhere(function ($w) use ($objectGone) {
                        $w->where('object_type', DmMessage::class)->where($objectGone('dm_messages', false));
                    });
            });
    }

    public static function remoteAction(RemoteReport $report, string $action, User $actor): bool
    {
        $user = User::whereProfileId($report->account_id)->first();
        $ogPublicStatuses = [];
        $ogUnlistedStatuses = [];
        $ogNonCwStatuses = [];

        switch ($action) {
            case 'mark-read':
                $report->action_taken_at = now();
                $report->save();
                break;
            case 'mark-all-read-by-domain':
                RemoteReport::whereInstanceId($report->instance_id)->update(['action_taken_at' => now()]);
                break;
            case 'cw-posts':
                $statuses = Status::find($report->status_ids);
                foreach ($statuses as $status) {
                    if ($report->account_id != $status->profile_id) {
                        continue;
                    }
                    if (! $status->is_nsfw) {
                        $ogNonCwStatuses[] = $status->id;
                    }
                    $status->is_nsfw = true;
                    $status->saveQuietly();
                    StatusService::del($status->id);
                }
                $report->action_taken_at = now();
                $report->save();
                break;
            case 'cw-all-posts':
                foreach (Status::whereProfileId($report->account_id)->lazyById(50, 'id') as $status) {
                    if ($status->is_nsfw || $status->reblog_of_id) {
                        continue;
                    }
                    if (! $status->is_nsfw) {
                        $ogNonCwStatuses[] = $status->id;
                    }
                    $status->is_nsfw = true;
                    $status->saveQuietly();
                    StatusService::del($status->id);
                }
                break;
            case 'unlist-posts':
                $statuses = Status::find($report->status_ids);
                foreach ($statuses as $status) {
                    if ($report->account_id != $status->profile_id) {
                        continue;
                    }
                    if ($status->scope === 'public') {
                        $ogPublicStatuses[] = $status->id;
                        $status->scope = 'unlisted';
                        $status->visibility = 'unlisted';
                        $status->saveQuietly();
                        StatusService::del($status->id);
                    }
                }
                $report->action_taken_at = now();
                $report->save();
                break;
            case 'unlist-all-posts':
                foreach (Status::whereProfileId($report->account_id)->lazyById(50, 'id') as $status) {
                    if ($status->visibility !== 'public' || $status->reblog_of_id) {
                        continue;
                    }
                    $ogPublicStatuses[] = $status->id;
                    $status->visibility = 'unlisted';
                    $status->scope = 'unlisted';
                    $status->saveQuietly();
                    StatusService::del($status->id);
                }
                break;
            case 'private-posts':
                $statuses = Status::find($report->status_ids);
                foreach ($statuses as $status) {
                    if ($report->account_id != $status->profile_id) {
                        continue;
                    }
                    if (in_array($status->scope, ['public', 'unlisted', 'private'])) {
                        if ($status->scope === 'public') {
                            $ogPublicStatuses[] = $status->id;
                        }
                        $status->scope = 'private';
                        $status->visibility = 'private';
                        $status->saveQuietly();
                        StatusService::del($status->id);
                    }
                }
                $report->action_taken_at = now();
                $report->save();
                break;
            case 'private-all-posts':
                foreach (Status::whereProfileId($report->account_id)->lazyById(50, 'id') as $status) {
                    if (! in_array($status->visibility, ['public', 'unlisted']) || $status->reblog_of_id) {
                        continue;
                    }
                    if ($status->visibility === 'public') {
                        $ogPublicStatuses[] = $status->id;
                    } elseif ($status->visibility === 'unlisted') {
                        $ogUnlistedStatuses[] = $status->id;
                    }
                    $status->visibility = 'private';
                    $status->scope = 'private';
                    $status->saveQuietly();
                    StatusService::del($status->id);
                }
                break;
            case 'delete-posts':
                $statuses = Status::find($report->status_ids);
                foreach ($statuses as $status) {
                    if ($report->account_id != $status->profile_id) {
                        continue;
                    }
                    StatusDelete::dispatch($status);
                }
                $report->action_taken_at = now();
                $report->save();
                break;
            case 'mark-all-read-by-username':
                RemoteReport::whereNull('action_taken_at')->whereAccountId($report->account_id)->update(['action_taken_at' => now()]);
                break;

            default:
                return false;
        }

        if ($ogPublicStatuses && count($ogPublicStatuses)) {
            Storage::disk('local')->put('mod-log-cache/'.$report->account_id.'/'.now()->format('Y-m-d').'-og-public-statuses.json', json_encode($ogPublicStatuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        if ($ogNonCwStatuses && count($ogNonCwStatuses)) {
            Storage::disk('local')->put('mod-log-cache/'.$report->account_id.'/'.now()->format('Y-m-d').'-og-noncw-statuses.json', json_encode($ogNonCwStatuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        if ($ogUnlistedStatuses && count($ogUnlistedStatuses)) {
            Storage::disk('local')->put('mod-log-cache/'.$report->account_id.'/'.now()->format('Y-m-d').'-og-unlisted-statuses.json', json_encode($ogUnlistedStatuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        ModLogService::boot()
            ->user($actor)
            ->objectUid($user ? $user->id : null)
            ->objectId($report->id)
            ->objectType('App\Models\Report::class')
            ->action('admin.report.moderate')
            ->metadata([
                'action' => $action,
                'duration_active' => now()->parse($report->created_at)->diffForHumans(),
            ])
            ->accessLevel('admin')
            ->save();

        if ($report->status_ids) {
            foreach ($report->status_ids as $sid) {
                RemoteReport::whereNull('action_taken_at')
                    ->whereJsonContains('status_ids', [$sid])
                    ->update(['action_taken_at' => now()]);
            }
        }

        return true;
    }

    public static function spamAction(AccountInterstitial $appeal, string $action, User $actor): void
    {
        $meta = json_decode($appeal->meta);

        if ($action == 'mark-read') {
            $appeal->is_spam = true;
            $appeal->appeal_handled_at = now();
            $appeal->save();
            PublicTimelineService::del($appeal->item_id);
        }

        if ($action == 'mark-not-spam') {
            $status = $appeal->status;
            $status->is_nsfw = $meta->is_nsfw;
            self::restorePublic($status);
            $status->save();

            $appeal->is_spam = false;
            $appeal->appeal_handled_at = now();
            $appeal->save();

            Notification::whereAction('autospam.warning')
                ->whereProfileId($appeal->user->profile_id)
                ->get()
                ->each(function ($n) use ($appeal) {
                    NotificationService::del($appeal->user->profile_id, $n->id);
                    $n->forceDelete();
                });

            StatusService::del($status->id);
            StatusService::get($status->id);
            if ($status->scope === 'public' && $status->in_reply_to_id == null && $status->reblog_of_id == null) {
                PublicTimelineService::add($status->id);
            }
        }

        if ($action == 'mark-all-read') {
            AccountInterstitial::whereType('post.autospam')
                ->whereIn('item_type', ['App\Status', Status::class])
                ->whereNull('appeal_handled_at')
                ->whereUserId($appeal->user_id)
                ->update([
                    'appeal_handled_at' => now(),
                    'is_spam' => true,
                ]);
        }

        if ($action == 'mark-all-not-spam') {
            AccountInterstitial::whereType('post.autospam')
                ->whereIn('item_type', ['App\Status', Status::class])
                ->whereNull('appeal_handled_at')
                ->whereUserId($appeal->user_id)
                ->get()
                ->each(function ($report) {
                    $report->is_spam = false;
                    $report->appeal_handled_at = now();
                    $report->save();
                    $status = Status::find($report->item_id);
                    if ($status) {
                        $status->is_nsfw = json_decode($report->meta)->is_nsfw;
                        self::restorePublic($status);
                        $status->save();
                        StatusService::del($status->id);
                    }
                    Notification::whereAction('autospam.warning')
                        ->whereProfileId($report->user->profile_id)
                        ->get()
                        ->each(function ($n) use ($report) {
                            NotificationService::del($report->user->profile_id, $n->id);
                            $n->forceDelete();
                        });
                });
        }

        if ($action == 'delete-profile') {
            $user = User::findOrFail($appeal->user_id);
            $profile = $user->profile;

            if ($user->is_admin == true) {
                $mid = $actor->id;
                abort_if($user->id < $mid, 403, 'You cannot delete an admin account.');
            }

            $ts = now()->addMonth();
            $user->status = 'delete';
            $profile->status = 'delete';
            $user->delete_after = $ts;
            $profile->delete_after = $ts;
            $user->save();
            $profile->save();

            $appeal->appeal_handled_at = now();
            $appeal->save();

            ModLogService::boot()
                ->objectUid($user->id)
                ->objectId($user->id)
                ->objectType('App\Models\User::class')
                ->user($actor)
                ->action('admin.user.delete')
                ->accessLevel('admin')
                ->save();

            Cache::forget('profiles:private');
            DeleteAccountPipeline::dispatch($user);
        }
    }

    public static function appealAction(AccountInterstitial $appeal, string $action, User $actor): void
    {
        if ($action === 'dismiss') {
            $appeal->appeal_handled_at = now();
            $appeal->save();
            Cache::forget('admin-dash:reports:ai-count');

            return;
        }

        if ($appeal->type === 'post.autospam') {
            self::spamAction($appeal, 'mark-not-spam', $actor);
            Cache::forget('admin-dash:reports:ai-count');
            Cache::forget('admin-dash:reports:spam-count');

            return;
        }

        $status = null;
        switch ($appeal->type) {
            case 'post.cw':
                $status = $appeal->status;
                $status->is_nsfw = false;
                $status->save();
                break;

            case 'post.unlist':
                $status = $appeal->status;
                self::restorePublic($status);
                $status->save();
                break;
        }

        $appeal->appeal_handled_at = now();
        $appeal->save();
        if ($status) {
            StatusService::del($status->id, true);
        }
        Cache::forget('admin-dash:reports:ai-count');
    }

    public static function restorePublic(Status $status): void
    {
        if ($status->scope === 'archived') {
            StatusArchived::whereStatusId($status->id)->whereOriginalScope('unlisted')->update(['original_scope' => 'public']);

            return;
        }

        if ($status->scope === 'unlisted') {
            $status->scope = 'public';
            $status->visibility = 'public';
        }
    }

    public static function deleteLocalAccount(User $actor, User $user, Profile $profile): void
    {
        $ts = now()->addMonth();

        DB::table('oauth_access_tokens')->whereUserId($user->id)->delete();
        DB::table('oauth_auth_codes')->whereUserId($user->id)->delete();

        $user->email = $user->id;
        $user->password = '';
        $user->status = 'delete';
        $user->delete_after = $ts;
        $user->save();

        $profile->status = 'delete';
        $profile->delete_after = $ts;
        $profile->save();

        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\Models\User::class')
            ->user($actor)
            ->action('admin.user.delete')
            ->accessLevel('admin')
            ->save();

        AccountService::del($profile->id);
        Cache::forget('profiles:private');
        DeleteAccountPipeline::dispatch($user)->onQueue('high');
    }

    public static function remoteDeleteAccount(RemoteReport $report, User $actor, bool $ban): array
    {
        $action = $ban ? 'block-username-ip-delete' : 'delete-account';
        $profile = $report->account_id ? Profile::find($report->account_id) : null;
        $user = $profile && $profile->user_id && $profile->domain === null ? $profile->user : null;

        if (! $user) {
            return ['error' => 'The reported account is not a local account.'];
        }

        if ($user->is_admin) {
            return ['error' => 'You cannot delete admin accounts.'];
        }

        if (in_array($user->status, ['delete', 'deleted'], true) || in_array($profile->status, ['delete', 'deleted'], true)) {
            return ['error' => 'This account is already being deleted.'];
        }

        if ($ban) {
            if (! config('pixelfed.account_deletion')) {
                return ['error' => 'Account deletion is disabled on this server.'];
            }

            if ($error = self::blockAndDeleteError($user, $profile)) {
                return ['error' => $error];
            }
        }

        $closedRemote = RemoteReport::whereNull('action_taken_at')
            ->where('account_id', $profile->id)
            ->update([
                'action_taken_at' => now(),
                'action_taken_by_account_id' => $actor->profile_id,
                'action_taken_meta' => json_encode(['action' => $action]),
            ]);

        $closedLocal = Report::whereNull('admin_seen')
            ->where(function ($q) use ($profile) {
                $q->where('reported_profile_id', $profile->id)
                    ->orWhere(function ($w) use ($profile) {
                        $w->whereIn('object_type', [Profile::class, 'App\Profile'])
                            ->where('object_id', $profile->id);
                    });
            })
            ->update(['admin_seen' => now()]);

        $username = $user->username;
        $blocked = null;

        if ($ban) {
            $blocked = RegistrationBlockService::blockAccount($user, true, $actor->id);
            self::logBlockAndDelete($actor, $user, $blocked, true);
        }

        self::deleteLocalAccount($actor, $user, $profile);

        ModLogService::boot()
            ->user($actor)
            ->objectUid($user->id)
            ->objectId($report->id)
            ->objectType('App\Models\RemoteReport::class')
            ->action('admin.report.moderate')
            ->metadata([
                'action' => $action,
                'closed_remote' => $closedRemote,
                'closed_local' => $closedLocal,
                'duration_active' => now()->parse($report->created_at)->diffForHumans(),
            ])
            ->accessLevel('admin')
            ->save();

        return [
            'username' => $username,
            'closed_remote' => $closedRemote,
            'closed_local' => $closedLocal,
            'ip' => $blocked['ip'] ?? null,
            'blocked' => $blocked['blocked'] ?? [],
        ];
    }
}
