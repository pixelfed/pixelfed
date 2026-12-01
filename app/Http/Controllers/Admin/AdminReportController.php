<?php

namespace App\Http\Controllers\Admin;

use App\Http\Resources\Admin\AdminModeratedProfileResource;
use App\Http\Resources\AdminRemoteReport;
use App\Http\Resources\AdminReport;
use App\Http\Resources\AdminSpamReport;
use App\Jobs\DeletePipeline\DeleteAccountPipeline;
use App\Models\AccountInterstitial;
use App\Models\ModeratedProfile;
use App\Models\Profile;
use App\Models\RemoteReport;
use App\Models\Report;
use App\Models\Status;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Admin\ModerationService;
use App\Services\ModLogService;
use App\Services\PublicTimelineService;
use App\Services\RegistrationBlockService;
use App\Services\StatusService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

trait AdminReportController
{
    public function reports(Request $request)
    {
        $filter = $request->input('filter') == 'closed' ? 'closed' : 'open';
        $page = $request->input('page') ?? 1;

        $ai = Cache::remember('admin-dash:reports:ai-count', 3600, function () {
            return AccountInterstitial::whereNotNull('appeal_requested_at')->whereNull('appeal_handled_at')->count();
        });

        $spam = Cache::remember('admin-dash:reports:spam-count', 3600, function () {
            return AccountInterstitial::whereType('post.autospam')->whereNull('appeal_handled_at')->count();
        });

        $mailVerifications = Redis::scard('email:manual');

        if ($filter === 'open' && $page == 1) {
            $reports = Cache::remember('admin-dash:reports:list-cache', 300, function () use ($filter) {
                return Report::whereHas('status')
                    ->whereHas('reportedUser')
                    ->whereHas('reporter')
                    ->orderBy('created_at', 'desc')
                    ->when($filter, function ($q, $filter) {
                        return $filter == 'open' ?
                            $q->whereNull('admin_seen') :
                            $q->whereNotNull('admin_seen');
                    })
                    ->paginate(6);
            });
        } else {
            $reports = Report::whereHas('status')
                ->whereHas('reportedUser')
                ->whereHas('reporter')
                ->orderBy('created_at', 'desc')
                ->when($filter, function ($q, $filter) {
                    return $filter == 'open' ?
                        $q->whereNull('admin_seen') :
                        $q->whereNotNull('admin_seen');
                })
                ->paginate(6);
        }

        return view('admin.reports.home', ['reports' => $reports, 'ai' => $ai, 'spam' => $spam, 'mailVerifications' => $mailVerifications]);
    }

    public function showReport(Request $request, $id)
    {
        $report = Report::with('status')->findOrFail($id);
        if ($request->has('ref') && $request->input('ref') == 'email') {
            return redirect('/i/admin/reports?tab=report&id='.$report->id);
        }

        return view('admin.reports.show', ['report' => $report]);
    }

    public function appeals(Request $request)
    {
        $appeals = AccountInterstitial::whereNotNull('appeal_requested_at')
            ->whereNull('appeal_handled_at')
            ->latest()
            ->paginate(6);

        return view('admin.reports.appeals', ['appeals' => $appeals]);
    }

    public function showAppeal(Request $request, $id)
    {
        $appeal = AccountInterstitial::whereNotNull('appeal_requested_at')
            ->whereNull('appeal_handled_at')
            ->findOrFail($id);
        $meta = json_decode($appeal->meta);

        return view('admin.reports.show_appeal', ['appeal' => $appeal, 'meta' => $meta]);
    }

    public function spam(Request $request)
    {
        $this->validate($request, [
            'tab' => 'sometimes|in:home,not-spam,spam,settings,custom,exemptions',
        ]);

        $tab = $request->input('tab', 'home');

        $openCount = Cache::remember('admin-dash:reports:spam-count', 3600, function () {
            return AccountInterstitial::whereType('post.autospam')
                ->whereNull('appeal_handled_at')
                ->count();
        });

        $monthlyCount = Cache::remember('admin-dash:reports:spam-count:30d', 43200, function () {
            return AccountInterstitial::whereType('post.autospam')
                ->where('created_at', '>', now()->subMonth())
                ->count();
        });

        $totalCount = Cache::remember('admin-dash:reports:spam-count:total', 43200, function () {
            return AccountInterstitial::whereType('post.autospam')->count();
        });

        $uncategorized = Cache::remember('admin-dash:reports:spam-sync', 3600, function () {
            return AccountInterstitial::whereType('post.autospam')
                ->whereIsSpam(null)
                ->whereNotNull('appeal_handled_at')
                ->exists();
        });

        $avg = Cache::remember('admin-dash:reports:spam-count:avg', 43200, function () {
            if (! db_is_mysql_maria()) {
                return 0;
            }

            return DB::query()
                ->fromSub(
                    AccountInterstitial::selectRaw('count(id) as counter')
                        ->whereType('post.autospam')
                        ->groupBy('user_id'),
                    'agg'
                )
                ->avg('counter');
        });

        $avgOpen = Cache::remember('admin-dash:reports:spam-count:avgopen', 43200, function () {
            if (! db_is_mysql_maria()) {
                return '0';
            }
            $seconds = AccountInterstitial::selectRaw('AVG(TIME_TO_SEC(TIMEDIFF(appeal_handled_at, created_at))) AS timediff')->whereType('post.autospam')->whereNotNull('appeal_handled_at')->where('created_at', '>', now()->subMonth())->get();
            if (! $seconds) {
                return '0';
            }
            $mins = floor($seconds->avg('timediff') / 60);

            if ($mins < 60) {
                return $mins.' min(s)';
            }

            if ($mins < 2880) {
                return floor($mins / 60).' hour(s)';
            }

            return floor($mins / 60 / 24).' day(s)';
        });
        $avgCount = $totalCount && $avg ? floor($totalCount / $avg) : '0';

        if (in_array($tab, ['home', 'spam', 'not-spam'])) {
            $appeals = AccountInterstitial::whereType('post.autospam')
                ->when($tab, function ($q, $tab) {
                    switch ($tab) {
                        case 'home':
                            return $q->whereNull('appeal_handled_at');
                        case 'spam':
                            return $q->whereIsSpam(true);
                        case 'not-spam':
                            return $q->whereIsSpam(false);
                    }
                })
                ->latest()
                ->paginate(6);

            if ($tab !== 'home') {
                $appeals = $appeals->appends(['tab' => $tab]);
            }
        } else {
            $appeals = new class
            {
                public function count(): int
                {
                    return 0;
                }

                public function render(): void {}
            };
        }

        return view('admin.reports.spam', ['tab' => $tab, 'appeals' => $appeals, 'openCount' => $openCount, 'monthlyCount' => $monthlyCount, 'totalCount' => $totalCount, 'avgCount' => $avgCount, 'avgOpen' => $avgOpen, 'uncategorized' => $uncategorized]);
    }

    public function showSpam(Request $request, $id)
    {
        $appeal = AccountInterstitial::whereType('post.autospam')
            ->findOrFail($id);
        if ($request->has('ref') && $request->input('ref') == 'email') {
            return redirect('/i/admin/reports?tab=autospam&id='.$appeal->id);
        }
        $meta = json_decode($appeal->meta);

        return view('admin.reports.show_spam', ['appeal' => $appeal, 'meta' => $meta]);
    }

    public function fixUncategorizedSpam(Request $request)
    {
        if (Cache::get('admin-dash:reports:spam-sync-active')) {
            return redirect('/i/admin/reports/autospam');
        }

        Cache::put('admin-dash:reports:spam-sync-active', 1, 900);

        AccountInterstitial::chunk(500, function ($reports) {
            foreach ($reports as $report) {
                if (! in_array($report->item_type, ['App\Status', Status::class])) {
                    continue;
                }

                if ($report->type != 'post.autospam') {
                    continue;
                }

                if ($report->is_spam != null) {
                    continue;
                }

                $status = StatusService::get($report->item_id, false);
                if (! $status) {
                    return;
                }
                $scope = $status['visibility'];
                $report->is_spam = $scope == 'unlisted';
                $report->in_violation = $report->is_spam;
                $report->severity_index = 1;
                $report->save();
            }
        });

        Cache::forget('admin-dash:reports:spam-sync');

        return redirect('/i/admin/reports/autospam');
    }

    public function updateSpam(Request $request, $id)
    {
        $this->validate($request, [
            'action' => 'required|in:dismiss,approve,dismiss-all,approve-all,delete-account,mark-spammer',
        ]);

        $action = $request->input('action');
        $appeal = AccountInterstitial::whereType('post.autospam')
            ->whereNull('appeal_handled_at')
            ->findOrFail($id);

        $meta = json_decode($appeal->meta);
        $res = ['status' => 'success'];
        $now = now();
        Cache::forget('admin-dash:reports:spam-count:total');
        Cache::forget('admin-dash:reports:spam-count:30d');

        if ($action == 'delete-account') {
            if (config('pixelfed.account_deletion') == false) {
                abort(404);
            }

            $user = User::findOrFail($appeal->user_id);
            $profile = $user->profile;

            if ($user->is_admin == true) {
                $mid = $request->user()->id;
                abort_if($user->id < $mid, 403);
            }

            $ts = now()->addMonth();
            $user->status = 'delete';
            $profile->status = 'delete';
            $user->delete_after = $ts;
            $profile->delete_after = $ts;
            $user->save();
            $profile->save();

            ModLogService::boot()
                ->objectUid($user->id)
                ->objectId($user->id)
                ->objectType('App\Models\User::class')
                ->user($request->user())
                ->action('admin.user.delete')
                ->accessLevel('admin')
                ->save();

            Cache::forget('profiles:private');
            DeleteAccountPipeline::dispatch($user);

            return null;
        }

        if ($action == 'dismiss') {
            $appeal->is_spam = true;
            $appeal->appeal_handled_at = $now;
            $appeal->save();

            Cache::forget('pf:bouncer_v0:exemption_by_pid:'.$appeal->user->profile_id);
            Cache::forget('pf:bouncer_v0:recent_by_pid:'.$appeal->user->profile_id);
            Cache::forget('admin-dash:reports:spam-count');

            return $res;
        }

        if ($action == 'dismiss-all') {
            AccountInterstitial::whereType('post.autospam')
                ->whereItemType(Status::class)
                ->whereNull('appeal_handled_at')
                ->whereUserId($appeal->user_id)
                ->update(['appeal_handled_at' => $now, 'is_spam' => true]);
            Cache::forget('pf:bouncer_v0:exemption_by_pid:'.$appeal->user->profile_id);
            Cache::forget('pf:bouncer_v0:recent_by_pid:'.$appeal->user->profile_id);
            Cache::forget('admin-dash:reports:spam-count');

            return $res;
        }

        if ($action == 'approve-all') {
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
                        // Restore each status from its own appeal's snapshot,
                        // not the trigger appeal's, so mixed NSFW/SFW posts keep
                        // their own content-warning state.
                        $status->is_nsfw = json_decode($report->meta)->is_nsfw;
                        $status->scope = 'public';
                        $status->visibility = 'public';
                        $status->save();
                        StatusService::del($status->id, true);
                    }
                });
            Cache::forget('pf:bouncer_v0:exemption_by_pid:'.$appeal->user->profile_id);
            Cache::forget('pf:bouncer_v0:recent_by_pid:'.$appeal->user->profile_id);
            Cache::forget('admin-dash:reports:spam-count');

            return $res;
        }

        if ($action == 'mark-spammer') {
            AccountInterstitial::whereType('post.autospam')
                ->whereIn('item_type', ['App\Status', Status::class])
                ->whereNull('appeal_handled_at')
                ->whereUserId($appeal->user_id)
                ->update(['appeal_handled_at' => $now, 'is_spam' => true]);

            $pro = Profile::whereUserId($appeal->user_id)->firstOrFail();

            $pro->update([
                'unlisted' => true,
                'cw' => true,
                'no_autolink' => true,
            ]);

            // Tag the spammer's posts NSFW and drop them from the public
            // timeline. Never widen scope/visibility: promoting them to public
            // would leak the user's private and direct posts, and the profile
            // update above is restrictive by design.
            foreach (Status::whereProfileId($pro->id)->cursor() as $status) {
                $status->is_nsfw = true;
                $status->save();
                StatusService::del($status->id, true);
                PublicTimelineService::rem($status->id);
            }

            Cache::forget('pf:bouncer_v0:exemption_by_pid:'.$appeal->user->profile_id);
            Cache::forget('pf:bouncer_v0:recent_by_pid:'.$appeal->user->profile_id);
            Cache::forget('admin-dash:reports:spam-count');

            return $res;
        }

        $status = $appeal->status;
        $status->is_nsfw = $meta->is_nsfw;
        $status->scope = 'public';
        $status->visibility = 'public';
        $status->save();

        $appeal->is_spam = false;
        $appeal->appeal_handled_at = now();
        $appeal->save();

        StatusService::del($status->id);

        Cache::forget('pf:bouncer_v0:exemption_by_pid:'.$appeal->user->profile_id);
        Cache::forget('pf:bouncer_v0:recent_by_pid:'.$appeal->user->profile_id);
        Cache::forget('admin-dash:reports:spam-count');

        return $res;
    }

    public function updateAppeal(Request $request, $id)
    {
        $this->validate($request, [
            'action' => 'required|in:dismiss,approve',
        ]);

        $appeal = AccountInterstitial::whereNotNull('appeal_requested_at')
            ->whereNull('appeal_handled_at')
            ->findOrFail($id);

        ModerationService::appealAction($appeal, $request->input('action'), $request->user());

        return redirect('/i/admin/reports/appeals');
    }

    public function updateReport(Request $request, $id)
    {
        $this->validate($request, [
            'action' => 'required|string',
        ]);

        $action = $request->input('action');

        $actions = [
            'ignore',
            'cw',
            'unlist',
            'delete',
            'shadowban',
            'ban',
        ];

        if (! in_array($action, $actions)) {
            return abort(403);
        }

        $report = Report::findOrFail($id);

        $this->handleReportAction($report, $action);
        Cache::forget('admin-dash:reports:list-cache');

        return response()->json(['msg' => 'Success']);
    }

    public function handleReportAction(Report $report, $action)
    {
        $item = $report->reported();
        $report->admin_seen = now();

        switch ($action) {
            case 'ignore':
                $report->not_interested = true;
                break;

            case 'cw':
                Cache::forget('status:thumb:'.$item->id);
                $item->is_nsfw = true;
                $item->save();
                $report->nsfw = true;
                StatusService::del($item->id, true);
                break;

            case 'unlist':
                $item->visibility = 'unlisted';
                $item->save();
                Cache::forget('profiles:private');
                StatusService::del($item->id, true);
                break;

            case 'delete':
                // Todo: fire delete job
                $report->admin_seen = null;
                StatusService::del($item->id, true);
                break;

            case 'shadowban':
                // Todo: fire delete job
                $report->admin_seen = null;
                break;

            case 'ban':
                // Todo: fire delete job
                $report->admin_seen = null;
                break;

            default:
                $report->admin_seen = null;
                break;
        }

        $report->save();

        return $this;
    }

    protected function actionMap(): array
    {
        return [
            '1' => 'ignore',
            '2' => 'cw',
            '3' => 'unlist',
            '4' => 'delete',
            '5' => 'shadowban',
            '6' => 'ban',
        ];
    }

    public function bulkUpdateReport(Request $request)
    {
        $this->validate($request, [
            'action' => 'required|integer|min:1|max:10',
            'ids' => 'required|array',
        ]);
        $action = $this->actionMap()[$request->input('action')];
        $ids = $request->input('ids');
        $reports = Report::whereIn('id', $ids)->whereNull('admin_seen')->get();
        foreach ($reports as $report) {
            $this->handleReportAction($report, $action);
        }
        $res = [
            'message' => 'Success',
            'code' => 200,
        ];

        return response()->json($res);
    }

    public function reportMailVerifications(Request $request)
    {
        $ids = Redis::smembers('email:manual');
        $ignored = Redis::smembers('email:manual-ignored');
        $reports = [];
        if ($ids) {
            $reports = collect($ids)
                ->filter(function ($id) use ($ignored) {
                    return ! in_array($id, $ignored);
                })
                ->map(function ($id) {
                    $user = User::whereProfileId($id)->first();
                    if (! $user || $user->email_verified_at) {
                        return [];
                    }
                    $account = AccountService::get($id, true);
                    if (! $account) {
                        return [];
                    }
                    $account['email'] = $user->email;

                    return $account;
                })
                ->filter(function ($res) {
                    return $res && isset($res['id']);
                })
                ->values();
        }

        return view('admin.reports.mail_verification', ['reports' => $reports, 'ignored' => $ignored]);
    }

    public function reportMailVerifyIgnore(Request $request)
    {
        $id = $request->input('id');
        Redis::sadd('email:manual-ignored', $id);

        return redirect('/i/admin/reports');
    }

    public function reportMailVerifyApprove(Request $request)
    {
        $id = $request->input('id');
        $user = User::whereProfileId($id)->firstOrFail();
        Redis::srem('email:manual', $id);
        Redis::srem('email:manual-ignored', $id);
        $user->email_verified_at = now();
        $user->save();

        return redirect('/i/admin/reports');
    }

    public function reportMailVerifyClearIgnored(Request $request): array
    {
        Redis::del('email:manual-ignored');

        return [200];
    }

    public function reportsStats(Request $request): array
    {
        $stats = [
            'total' => Report::count(),
            'open' => Report::whereNull('admin_seen')->count(),
            'closed' => Report::whereNotNull('admin_seen')->count(),
            'autospam' => AccountInterstitial::whereType('post.autospam')->count(),
            'autospam_open' => AccountInterstitial::whereType('post.autospam')->whereNull(['appeal_handled_at'])->count(),
            'appeals' => AccountInterstitial::whereNotNull('appeal_requested_at')->whereNull('appeal_handled_at')->count(),
            'remote_open' => RemoteReport::whereNull('action_taken_at')->count(),
            'email_verification_requests' => Redis::scard('email:manual'),
        ];

        return $stats;
    }

    public function reportsApiAll(Request $request)
    {
        $filter = $request->input('filter') == 'closed' ? 'closed' : 'open';

        $reports = AdminReport::collection(
            Report::orderBy('id', 'desc')
                ->when($filter, function ($q, $filter) {
                    return $filter == 'open' ?
                        $q->whereNull('admin_seen') :
                        $q->whereNotNull('admin_seen');
                })
                ->groupBy(['id', 'object_id', 'object_type', 'profile_id'])
                ->cursorPaginate(6)
                ->withQueryString()
        );

        return $reports;
    }

    public function reportsApiRemote(Request $request)
    {
        $filter = $request->input('filter') == 'closed' ? 'closed' : 'open';

        $reports = AdminRemoteReport::collection(
            RemoteReport::orderBy('id', 'desc')
                ->when($filter, function ($q, $filter) {
                    return $filter == 'open' ?
                        $q->whereNull('action_taken_at') :
                        $q->whereNotNull('action_taken_at');
                })
                ->cursorPaginate(6)
                ->withQueryString()
        );

        return $reports;
    }

    public function reportsApiGet(Request $request, $id)
    {
        $report = Report::findOrFail($id);

        return new AdminReport($report);
    }

    public function reportsApiHandle(Request $request)
    {
        $this->validate($request, [
            'object_id' => 'required',
            'object_type' => 'required',
            'id' => 'required',
            'action' => 'required|in:ignore,nsfw,unlist,private,delete,delete-all,block-ip-delete,block-username-ip-delete',
            'action_type' => 'required|in:post,profile,story',
        ]);

        $report = Report::whereObjectId($request->input('object_id'))->findOrFail($request->input('id'));

        if (in_array($request->input('action'), ['block-ip-delete', 'block-username-ip-delete'], true)) {
            return $this->reportsBlockAndDelete($request, $report, $request->input('action') === 'block-username-ip-delete');
        }

        if ($request->input('action_type') === 'profile') {
            return $this->reportsHandleProfileAction($report, $request->input('action'));
        }
        if ($request->input('action_type') === 'post') {
            return $this->reportsHandleStatusAction($report, $request->input('action'));
        }

        if ($request->input('action_type') === 'story') {
            return $this->reportsHandleStoryAction($report, $request->input('action'));
        }

        return $report;
    }

    protected function reportsBlockAndDelete(Request $request, Report $report, bool $blockUsername): JsonResponse
    {
        $result = ModerationService::blockAndDeleteReported($report, $request->user(), $blockUsername);

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], 422);
        }

        return response()->json($result);
    }

    protected function blockAndDeleteError(?User $user, ?Profile $profile = null): ?string
    {
        return ModerationService::blockAndDeleteError($user, $profile);
    }

    protected function logBlockAndDelete(User $admin, User $user, array $result, bool $blockUsername): void
    {
        ModerationService::logBlockAndDelete($admin, $user, $result, $blockUsername);
    }

    public function reportsApiCloseByReporter(Request $request): JsonResponse
    {
        $this->validate($request, [
            'id' => 'required|integer|min:1',
        ]);

        $report = Report::findOrFail($request->input('id'));
        $closed = ModerationService::closeByReporter($report, $request->user());
        $reporter = AccountService::get($report->profile_id, true);

        return response()->json([
            'closed' => $closed,
            'reporter' => $reporter['acct'] ?? null,
        ]);
    }

    public function reportsApiCleanupPreview(Request $request): JsonResponse
    {
        return response()->json([
            'count' => $this->reportsInvalidQuery()->count(),
        ]);
    }

    public function reportsApiCleanup(Request $request): JsonResponse
    {
        $closed = $this->reportsInvalidQuery()->update(['admin_seen' => now()]);

        return response()->json([
            'closed' => $closed,
        ]);
    }

    protected function reportsInvalidQuery(): Builder
    {
        return ModerationService::invalidReports();
    }

    protected function reportsHandleStoryAction($report, $action)
    {
        return ModerationService::storyAction($report, $action, request()->user()) ? [200] : null;
    }

    protected function reportsHandleProfileAction($report, $action)
    {
        return ModerationService::profileAction($report, $action, request()->user()) ? [200] : null;
    }

    protected function reportsResolveReportedProfile($report): ?Profile
    {
        return ModerationService::resolveReportedProfile($report);
    }

    protected function reportsDeleteProfile($report, Profile $profile): void
    {
        ModerationService::deleteProfile($report, $profile, request()->user());
    }

    protected function reportsHandleStatusAction($report, $action)
    {
        return ModerationService::statusAction($report, $action, request()->user()) ? [200] : null;
    }

    public function reportsApiSpamAll(Request $request)
    {
        $tab = $request->input('tab', 'home');

        $appeals = AdminSpamReport::collection(
            AccountInterstitial::orderBy('id', 'desc')
                ->whereType('post.autospam')
                ->whereNull('appeal_handled_at')
                ->cursorPaginate(6)
                ->withQueryString()
        );

        return $appeals;
    }

    public function reportsApiSpamHandle(Request $request): array|JsonResponse
    {
        $this->validate($request, [
            'id' => 'required',
            'action' => 'required|in:mark-read,mark-not-spam,mark-all-read,mark-all-not-spam,delete-profile,block-ip-delete-profile,block-username-ip-delete-profile',
        ]);

        $action = $request->input('action');

        abort_if(
            in_array($action, ['delete-profile', 'block-ip-delete-profile', 'block-username-ip-delete-profile'], true) &&
                ! config('pixelfed.account_deletion'),
            404,
            "Cannot delete profile, account_deletion is disabled.\n\n Set `ACCOUNT_DELETION=true` in .env and re-cache config."
        );

        $report = AccountInterstitial::with('user')
            ->whereType('post.autospam')
            ->whereNull('appeal_handled_at')
            ->findOrFail($request->input('id'));

        $blockResult = null;

        if (in_array($action, ['block-ip-delete-profile', 'block-username-ip-delete-profile'], true)) {
            $blockUsername = $action === 'block-username-ip-delete-profile';

            if ($error = $this->blockAndDeleteError($report->user, $report->user?->profile)) {
                return response()->json(['error' => $error], 422);
            }

            $blockResult = RegistrationBlockService::blockAccount($report->user, $blockUsername, $request->user()->id);
            $this->logBlockAndDelete($request->user(), $report->user, $blockResult, $blockUsername);
            $action = 'delete-profile';
        }

        $this->reportsHandleSpamAction($report, $action);
        Cache::forget('admin-dash:reports:spam-count');
        Cache::forget('pf:bouncer_v0:exemption_by_pid:'.$report->user->profile_id);
        Cache::forget('pf:bouncer_v0:recent_by_pid:'.$report->user->profile_id);

        if ($blockResult !== null) {
            return response()->json(array_merge($blockResult, ['action' => $request->input('action')]));
        }

        return [$action, $report];
    }

    public function reportsHandleSpamAction($appeal, $action)
    {
        ModerationService::spamAction($appeal, $action, request()->user());
    }

    public function reportsApiSpamGet(Request $request, $id)
    {
        $report = AccountInterstitial::findOrFail($id);

        return new AdminSpamReport($report);
    }

    public function reportsApiRemoteHandle(Request $request): array
    {
        $this->validate($request, [
            'id' => 'required|exists:remote_reports,id',
            'action' => 'required|in:'.implode(',', ModerationService::REMOTE_ACTIONS),
        ]);

        $report = RemoteReport::findOrFail($request->input('id'));
        ModerationService::remoteAction($report, $request->input('action'), $request->user());

        return [200];
    }

    public function reportsApiRemoteDeleteAccount(Request $request): JsonResponse
    {
        $this->validate($request, [
            'id' => 'required|integer|exists:remote_reports,id',
            'ban' => 'sometimes|boolean',
        ]);

        $report = RemoteReport::findOrFail($request->input('id'));
        $result = ModerationService::remoteDeleteAccount($report, $request->user(), $request->boolean('ban'));

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], 422);
        }

        return response()->json($result);
    }

    protected function reportsDeleteLocalAccount(User $admin, User $user, Profile $profile): void
    {
        ModerationService::deleteLocalAccount($admin, $user, $profile);
    }

    public function getModeratedProfiles(Request $request)
    {
        $this->validate($request, [
            'search' => 'sometimes|string|min:3|max:120',
        ]);

        if ($request->filled('search')) {
            $query = '%'.$request->input('search').'%';
            $profiles = DB::table('moderated_profiles')
                ->join('profiles', 'moderated_profiles.profile_id', '=', 'profiles.id')
                ->where('profiles.username', 'LIKE', $query)
                ->select('moderated_profiles.*', 'profiles.username')
                ->orderByDesc('moderated_profiles.id')
                ->cursorPaginate(10);

            return AdminModeratedProfileResource::collection($profiles);
        }
        $profiles = ModeratedProfile::orderByDesc('id')->cursorPaginate(10);

        return AdminModeratedProfileResource::collection($profiles);
    }

    public function getModeratedProfile(Request $request)
    {
        $this->validate($request, [
            'id' => 'required',
        ]);

        $profile = ModeratedProfile::findOrFail($request->input('id'));

        return new AdminModeratedProfileResource($profile);
    }

    public function exportModeratedProfiles(Request $request)
    {
        return response()->streamDownload(function () {
            $profiles = ModeratedProfile::get();
            $res = AdminModeratedProfileResource::collection($profiles);
            echo json_encode([
                '_pixelfed_export' => true,
                'meta' => [
                    'ns' => 'https://pixelfed.org',
                    'origin' => config('pixelfed.domain.app'),
                    'date' => now()->format('c'),
                    'type' => 'moderated-profiles',
                    'version' => '1.0',
                ],
                'data' => $res,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }, 'data-export.json');
    }

    public function deleteModeratedProfile(Request $request): array
    {
        $this->validate($request, [
            'id' => 'required',
        ]);

        $profile = ModeratedProfile::findOrFail($request->input('id'));

        ModLogService::boot()
            ->objectUid($profile->profile_id)
            ->objectId($profile->id)
            ->objectType('App\Models\ModeratedProfile::class')
            ->user(request()->user())
            ->action('admin.moderated-profiles.delete')
            ->metadata([
                'profile_url' => $profile->profile_url,
                'profile_id' => $profile->profile_id,
                'domain' => $profile->domain,
                'note' => $profile->note,
                'is_banned' => $profile->is_banned,
                'is_nsfw' => $profile->is_nsfw,
                'is_unlisted' => $profile->is_unlisted,
                'is_noautolink' => $profile->is_noautolink,
                'is_nodms' => $profile->is_nodms,
                'is_notrending' => $profile->is_notrending,
            ])
            ->accessLevel('admin')
            ->save();

        $profile->delete();

        return ['status' => 200, 'message' => 'Successfully deleted moderated profile!'];
    }

    public function updateModeratedProfile(Request $request): array
    {
        $this->validate($request, [
            'id' => 'required|exists:moderated_profiles',
            'note' => 'sometimes|nullable|string|max:500',
            'is_banned' => 'required|boolean',
            'is_noautolink' => 'required|boolean',
            'is_nodms' => 'required|boolean',
            'is_notrending' => 'required|boolean',
            'is_nsfw' => 'required|boolean',
            'is_unlisted' => 'required|boolean',
        ]);

        $fields = [
            'note',
            'is_banned',
            'is_noautolink',
            'is_nodms',
            'is_notrending',
            'is_nsfw',
            'is_unlisted',
        ];

        $profile = ModeratedProfile::findOrFail($request->input('id'));
        $profile->update($request->only($fields));

        ModLogService::boot()
            ->objectUid($profile->profile_id)
            ->objectId($profile->id)
            ->objectType('App\Models\ModeratedProfile::class')
            ->user(request()->user())
            ->action('admin.moderated-profiles.update')
            ->metadata($request->only($fields))
            ->accessLevel('admin')
            ->save();

        return [200];
    }

    public function createModeratedProfile(Request $request)
    {
        $this->validate($request, [
            'url' => 'required|url|starts_with:https://',
        ]);

        $url = $request->input('url');
        $host = parse_url($url, PHP_URL_HOST);

        abort_if($host === config('pixelfed.domain.app'), 400, 'You cannot add local users!');

        $exists = ModeratedProfile::whereProfileUrl($url)->exists();
        abort_if($exists, 400, 'Moderated profile already exists!');

        $profile = Profile::whereRemoteUrl($url)->first();

        if ($profile) {
            $rec = ModeratedProfile::updateOrCreate([
                'profile_id' => $profile->id,
            ], [
                'profile_url' => $profile->remote_url,
                'domain' => $profile->domain,
            ]);

            ModLogService::boot()
                ->objectUid($rec->profile_id)
                ->objectId($rec->id)
                ->objectType('App\Models\ModeratedProfile::class')
                ->user(request()->user())
                ->action('admin.moderated-profiles.create')
                ->metadata([
                    'profile_existed' => true,
                ])
                ->accessLevel('admin')
                ->save();

            return $rec;
        }

        $remoteSearch = Helpers::profileFetch($url);

        if ($remoteSearch) {
            $rec = ModeratedProfile::updateOrCreate([
                'profile_id' => $remoteSearch->id,
            ], [
                'profile_url' => $remoteSearch->remote_url,
                'domain' => $remoteSearch->domain,
            ]);

            ModLogService::boot()
                ->objectUid($rec->profile_id)
                ->objectId($rec->id)
                ->objectType('App\Models\ModeratedProfile::class')
                ->user(request()->user())
                ->action('admin.moderated-profiles.create')
                ->metadata([
                    'profile_existed' => false,
                ])
                ->accessLevel('admin')
                ->save();

            return $rec;
        }
        abort(400, 'Invalid account');
    }
}
