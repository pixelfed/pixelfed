<?php

namespace App\Http\Controllers\Admin;

use App\Jobs\DeletePipeline\DeleteAccountPipeline;
use App\Mail\AdminMessage;
use App\Models\ModLog;
use App\Models\Profile;
use App\Models\User;
use App\Services\AccountService;
use App\Services\IpDataService;
use App\Services\ModLogService;
use App\Services\RegistrationBlockService;
use App\Util\Database\DatabaseDriver;
use App\Util\Lexer\Autolink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Stevebauman\Purify\Facades\Purify;

trait AdminUserController
{
    public function users(Request $request)
    {
        $search = $request->has('a') && $request->query('a') == 'search' ? $request->query('q') : null;
        $col = $request->query('col', 'id');
        $dir = $request->query('dir', 'desc');
        $offset = $request->has('page') ? (int) $request->input('page') : 0;
        $limit = (int) $request->query('limit', 10);
        $trashed = $request->has('trashed');

        $queryParams = [];
        if ($search) {
            $queryParams['a'] = 'search';
            $queryParams['q'] = $search;
        }
        if ($request->has('col')) {
            $queryParams['col'] = $col;
        }
        if ($request->has('dir')) {
            $queryParams['dir'] = $dir;
        }
        if ($request->has('limit')) {
            $queryParams['limit'] = $limit;
        }
        if ($trashed) {
            $queryParams['trashed'] = '1';
        }

        $queryString = ! empty($queryParams) ? '&'.http_build_query($queryParams) : '';

        $pagination = [
            'prev' => $offset > 0 ? $offset - 1 : null,
            'next' => $offset + 1,
            'query' => $queryString,
        ];

        $users = User::select('id', 'username', 'status', 'profile_id', 'is_admin', 'email', 'app_register_ip', 'signup_country', 'signup_asn')
            ->orderBy($col, $dir)
            ->when($search, function ($q, $search) {
                return $this->usersApplySearch($q, $search);
            })
            ->when($offset > 0, function ($q) use ($offset, $limit) {
                return $q->offset($offset * $limit);
            })
            ->when($trashed, function ($q) {
                return $q->where(function ($w): void {
                    $w->where('status', 'deleted')->orWhereNotNull('delete_after');
                });
            }, function ($q) {
                return $q->whereNull('status')->whereNull('delete_after');
            })
            ->limit($limit)
            ->get()
            ->map(function ($u) {
                $u['account'] = AccountService::get($u->profile_id, true);

                return $u;
            });

        $ipDataAvailable = IpDataService::available();
        $lookups = $ipDataAvailable ? IpDataService::lookupMany($users->pluck('app_register_ip')->filter()->all()) : [];
        $networks = $users->mapWithKeys(fn ($u) => [
            $u->id => ($u->app_register_ip ? ($lookups[$u->app_register_ip] ?? null) : null)
                ?? IpDataService::fromStamp($u->signup_country, $u->signup_asn !== null ? (int) $u->signup_asn : null, $u->app_register_ip),
        ])->all();

        return view('admin.users.home', [
            'users' => $users,
            'pagination' => $pagination,
            'search' => $search,
            'col' => $col,
            'dir' => $dir,
            'limit' => $limit,
            'trashed' => $trashed,
            'networks' => $networks,
            'ipDataAvailable' => $ipDataAvailable,
        ]);
    }

    protected function usersApplySearch(Builder $query, string $search): Builder
    {
        if (preg_match('/^(asn|country|ip):\s*(\S+)$/i', trim($search), $m)) {
            $value = trim($m[2]);

            return match (strtolower($m[1])) {
                'asn' => $query->where('signup_asn', RegistrationBlockService::normalizeAsn($value) ?? 0),
                'country' => $query->where('signup_country', strtoupper(substr($value, 0, 2))),
                default => $query->where('app_register_ip', $value),
            };
        }

        $field = null;

        foreach (['bio', 'website'] as $prefix) {
            if (stripos($search, $prefix.':') === 0) {
                $field = $prefix;
                break;
            }
        }

        if (! $field) {
            return $query->where('username', 'like', "%{$search}%");
        }

        $term = trim(substr($search, strlen($field) + 1));
        $hasWildcard = str_contains($term, '*');
        $pattern = strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_', '*' => '%']);

        if ($field === 'bio' && ! $hasWildcard) {
            $pattern = '%'.$pattern.'%';
        }

        $operator = DatabaseDriver::isPgsql() ? 'ILIKE' : 'LIKE';

        return $query->whereExists(function ($sub) use ($field, $operator, $pattern): void {
            $sub->selectRaw('1')
                ->from('profiles')
                ->whereColumn('profiles.id', 'users.profile_id')
                ->whereNull('profiles.domain')
                ->whereRaw("profiles.{$field} {$operator} ? ESCAPE '!'", [$pattern]);
        });
    }

    public function userShow(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $profile = $user->profile;
        $signupIpBlock = $user->app_register_ip
            ? RegistrationBlockService::check(ip: $user->app_register_ip, record: false)
            : null;
        $sameIp = $user->app_register_ip
            ? User::query()
                ->where('app_register_ip', $user->app_register_ip)
                ->where('id', '!=', $user->id)
                ->orderByDesc('id')
                ->limit(10)
                ->get(['id', 'username', 'status', 'delete_after', 'profile_id', 'created_at'])
            : collect();
        $sameIpCount = $sameIp->count() < 10
            ? $sameIp->count()
            : User::query()->where('app_register_ip', $user->app_register_ip)->where('id', '!=', $user->id)->count();

        return view('admin.users.show', [
            'user' => $user,
            'profile' => $profile,
            'signupIpBlock' => $signupIpBlock,
            'network' => IpDataService::forUser($user),
            'ipDataAvailable' => IpDataService::available(),
            'sameIp' => $sameIp,
            'sameIpCount' => $sameIpCount,
        ]);
    }

    public function userEdit(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $profile = $user->profile;

        return view('admin.users.edit', ['user' => $user, 'profile' => $profile]);
    }

    public function userEditSubmit(Request $request, $id)
    {
        $this->validate($request, [
            'website' => 'nullable|url|max:120',
        ]);

        $user = User::findOrFail($id);
        $profile = $user->profile;
        $changed = false;
        $fields = [];

        if ($request->filled('name') && $request->input('name') != $user->name) {
            $fields['name'] = ['old' => $user->name, 'new' => $request->input('name')];
            $user->name = $profile->name = $request->input('name');
            $changed = true;
        }
        if ($request->filled('username') && $request->input('username') != $user->username) {
            $fields['username'] = ['old' => $user->username, 'new' => $request->input('username')];
            $user->username = $profile->username = $request->input('username');
            $changed = true;
        }
        if ($request->filled('email') && $request->input('email') != $user->email) {
            if (filter_var($request->input('email'), FILTER_VALIDATE_EMAIL) == false) {
                abort(500, 'Invalid email address');
            }
            $fields['email'] = ['old' => $user->email, 'new' => $request->input('email')];
            $user->email = $request->input('email');
            $changed = true;
        }
        if ($request->input('bio') != $profile->bio) {
            $fields['bio'] = ['old' => $user->bio, 'new' => $request->input('bio')];
            $profile->bio = $request->filled('bio')
                ? Autolink::create()->autolink(strip_tags(Purify::clean($request->input('bio'))))
                : null;
            $changed = true;
        }
        if ($request->input('website') != $profile->website) {
            $fields['website'] = ['old' => $user->website, 'new' => $request->input('website')];
            $profile->website = $request->input('website');
            $changed = true;
        }

        if ($changed === true) {
            ModLogService::boot()
                ->objectUid($user->id)
                ->objectId($user->id)
                ->objectType('App\User::class')
                ->user($request->user())
                ->action('admin.user.edit')
                ->metadata([
                    'fields' => $fields,
                ])
                ->accessLevel('admin')
                ->save();
            $profile->save();
            $user->save();
        }

        return redirect('/i/admin/users/show/'.$user->id);
    }

    public function userActivity(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $profile = $user->profile;
        $logs = $user->accountLog()->orderByDesc('created_at')->paginate(10);

        return view('admin.users.activity', ['user' => $user, 'profile' => $profile, 'logs' => $logs]);
    }

    public function userMessage(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $profile = $user->profile;

        return view('admin.users.message', ['user' => $user, 'profile' => $profile]);
    }

    public function userMessageSend(Request $request, $id)
    {
        $this->validate($request, [
            'message' => 'required|string|min:5|max:500',
        ]);
        $user = User::findOrFail($id);
        $profile = $user->profile;
        $message = $request->input('message');
        Mail::to($user->email)->send(new AdminMessage($message));
        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\User::class')
            ->user($request->user())
            ->action('admin.user.mail')
            ->metadata([
                'message' => $message,
            ])
            ->accessLevel('admin')
            ->save();

        return redirect('/i/admin/users/show/'.$user->id);
    }

    public function userModTools(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $profile = $user->profile;

        return view('admin.users.modtools', ['user' => $user, 'profile' => $profile]);
    }

    public function userModLogs(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $profile = $user->profile;
        $logs = ModLog::whereObjectUid($user->id)
            ->orderByDesc('created_at')
            ->simplePaginate(10);

        return view('admin.users.modlogs', ['user' => $user, 'profile' => $profile, 'logs' => $logs]);
    }

    public function userModLogsMessage(Request $request, $id)
    {
        $this->validate($request, [
            'message' => 'required|string|min:5|max:500',
        ]);
        $user = User::findOrFail($id);
        $profile = $user->profile;
        $msg = $request->input('message');
        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\User::class')
            ->user($request->user())
            ->message($msg)
            ->accessLevel('admin')
            ->save();

        return redirect('/i/admin/users/modlogs/'.$user->id);
    }

    public function userDelete(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $profile = $user->profile;

        return view('admin.users.delete', ['user' => $user, 'profile' => $profile]);
    }

    public function userDeleteProcess(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $profile = $user->profile;

        if (config('pixelfed.account_deletion') == false) {
            abort(404);
        }

        if ($user->is_admin == true) {
            $mid = $request->user()->id;
            abort_if($user->id < $mid, 403);
        }

        $this->userMarkForDeletion($request->user(), $user, $profile);

        $msg = "Successfully deleted {$user->username}!";
        $request->session()->flash('status', $msg);

        return redirect('/i/admin/users/list');
    }

    public function userBlockDeleteProcess(Request $request, $id): JsonResponse
    {
        if (! config('pixelfed.account_deletion')) {
            return response()->json(['error' => 'Account deletion is disabled on this server.'], 422);
        }

        $user = User::findOrFail($id);
        $profile = $user->profile;

        if (! $profile) {
            return response()->json(['error' => 'This account has no profile.'], 422);
        }

        if ($error = $this->blockAndDeleteError($user, $profile)) {
            return response()->json(['error' => $error], 422);
        }

        $result = RegistrationBlockService::blockAccount($user, true, $request->user()->id);
        $this->logBlockAndDelete($request->user(), $user, $result, true);
        $this->userMarkForDeletion($request->user(), $user, $profile);

        return response()->json($result);
    }

    protected function userMarkForDeletion(User $admin, User $user, Profile $profile): void
    {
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
            ->objectType('App\User::class')
            ->user($admin)
            ->action('admin.user.delete')
            ->accessLevel('admin')
            ->save();

        Cache::forget('profiles:private');
        DeleteAccountPipeline::dispatch($user);
    }

    public function userModerate(Request $request)
    {
        $this->validate($request, [
            'profile_id' => 'required|exists:profiles,id',
            'action' => 'required|in:cw,no_autolink,unlisted',
        ]);

        $pid = $request->input('profile_id');
        $action = $request->input('action');
        $profile = Profile::findOrFail($pid);

        if ($profile->user->is_admin == true) {
            $mid = $request->user()->id;
            abort_if($profile->user_id < $mid, 403);
        }

        $msg = 'Success!';
        switch ($action) {
            case 'cw':
                $profile->cw = ! $profile->cw;
                $msg = 'Success!';
                break;

            case 'no_autolink':
                $profile->no_autolink = ! $profile->no_autolink;
                $msg = 'Success!';
                break;

            case 'unlisted':
                $profile->unlisted = ! $profile->unlisted;
                $msg = 'Success!';
                break;
        }

        $profile->save();

        ModLogService::boot()
            ->objectUid($profile->user_id)
            ->objectId($profile->user_id)
            ->objectType('App\User::class')
            ->user($request->user())
            ->action('admin.user.moderate')
            ->metadata([
                'action' => $action,
                'message' => $msg,
            ])
            ->accessLevel('admin')
            ->save();

        $request->session()->flash('status', $msg);

        return redirect('/i/admin/users/modtools/'.$profile->user_id);
    }

    public function userModLogDelete(Request $request, $id)
    {
        $this->validate($request, [
            'mid' => 'required|integer|exists:mod_logs,id',
        ]);
        $user = User::findOrFail($id);
        $uid = $request->user()->id;
        $mid = $request->input('mid');
        $ml = ModLog::whereUserId($uid)->findOrFail($mid)->delete();
        $msg = 'Successfully deleted modlog comment!';
        $request->session()->flash('status', $msg);

        return redirect('/i/admin/users/modlogs/'.$user->id);
    }
}
