<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Follower;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Models\Profile;
use App\Services\AccountService;
use App\Services\Groups\GroupActivityPubService;
use App\Services\Groups\GroupNotificationService;
use App\Services\GroupService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class GroupsSearchController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function inviteFriendsToGroup(Request $request): array
    {
        abort_if(! $request->user(), 404);
        $this->validate($request, [
            'uids' => 'required',
            'g' => 'required|integer',
        ]);
        $uid = $request->input('uids');
        $gid = $request->integer('g');
        $pid = $request->user()->profile_id;
        $group = Group::findOrFail($gid);
        abort_if(! $group->isMember($pid), 404);
        abort_if(
            GroupInvitation::whereGroupId($group->id)
                ->whereFromProfileId($pid)
                ->count() >= 20,
            422,
            'Invite limit reached'
        );

        $candidateIds = collect($uid)
            ->filter(fn ($u): bool => $u != $pid)
            ->unique()
            ->values();

        $profiles = Profile::whereIn('id', $candidateIds)->get();

        $followedIds = Follower::whereFollowingId($pid)
            ->whereIn('profile_id', $profiles->pluck('id'))
            ->pluck('profile_id')
            ->all();

        $alreadyInvitedIds = GroupInvitation::whereGroupId($group->id)
            ->whereIn('to_profile_id', $profiles->pluck('id'))
            ->pluck('to_profile_id')
            ->merge(GroupMember::whereGroupId($group->id)->whereIn('profile_id', $profiles->pluck('id'))->pluck('profile_id'))
            ->all();

        $profiles
            ->filter(fn ($u): bool => in_array($u->id, $followedIds))
            ->filter(fn ($u): bool => ! in_array($u->id, $alreadyInvitedIds))
            ->filter(fn ($u): bool => ! GroupService::isBlocked($group->id, $u->id))
            ->each(function ($u) use ($group, $pid) {
                $gi = new GroupInvitation;
                $gi->group_id = $group->id;
                $gi->from_profile_id = $pid;
                $gi->to_profile_id = $u->id;
                $gi->role = $group->selfRole($pid);
                $gi->to_local = $u->domain == null;
                $gi->from_local = true;
                $gi->save();
                GroupNotificationService::notify((int) $u->id, (int) $pid, 'group:invite', (int) $group->id, Group::class);
            });

        return [200];
    }

    public function searchFriendsToInvite(Request $request)
    {
        abort_if(! $request->user(), 404);
        $this->validate($request, [
            'q' => 'required|min:2|max:40',
            'g' => 'required',
            'v' => 'required|in:0.2',
        ]);
        $q = $request->input('q');
        $gid = $request->input('g');
        $pid = $request->user()->profile_id;
        $group = Group::findOrFail($gid);
        abort_if(! $group->isMember($pid), 404);

        $res = Profile::where('username', 'like', "%{$q}%")
            ->whereNull('profiles.domain')
            ->join('followers', 'profiles.id', '=', 'followers.profile_id')
            ->where('followers.following_id', $pid)
            ->take(10)
            ->get()
            ->filter(function ($p) use ($group) {
                return $group->isMember($p->id) == false;
            })
            ->filter(function ($p) use ($group, $pid) {
                return GroupInvitation::whereGroupId($group->id)
                    ->whereFromProfileId($pid)
                    ->whereToProfileId($p->id)
                    ->exists() == false;
            })
            ->map(function ($gm) use ($gid) {
                $a = AccountService::get($gm->id);

                return [
                    'id' => (string) $gm->id,
                    'username' => $a['acct'],
                    'url' => url("/groups/{$gid}/user/{$a['id']}?rf=group_search"),
                ];
            })
            ->values();

        return $res;
    }

    public function searchGlobalResults(Request $request)
    {
        abort_if(! $request->user(), 404);
        $this->validate($request, [
            'q' => 'required|min:2|max:140',
            'v' => 'required|in:0.2',
        ]);
        $q = $request->input('q');

        if (str_starts_with($q, 'https://')) {
            $res = Helpers::getSignedFetch($q);
            if ($res && $res = json_decode($res, true)) {
            }
            if ($res && isset($res['type']) && in_array($res['type'], ['Group', 'Note', 'Page'])) {
                if ($res['type'] === 'Group') {
                    return GroupActivityPubService::fetchGroup($q, true);
                }
                $resp = GroupActivityPubService::fetchGroupPost($q, true);
                $resp['name'] = 'Group Post';
                $resp['url'] = '/groups/'.$resp['group_id'].'/p/'.$resp['id'];

                return [$resp];
            }
        }

        return Group::whereNull('status')
            ->where('name', 'like', '%'.$q.'%')
            ->orderBy('id')
            ->take(10)
            ->pluck('id')
            ->map(function ($group) {
                return GroupService::get($group);
            });
    }

    public function searchLocalAutocomplete(Request $request)
    {
        abort_if(! $request->user(), 404);
        $this->validate($request, [
            'q' => 'required|min:2|max:40',
            'g' => 'required',
            'v' => 'required|in:0.2',
        ]);
        $q = $request->input('q');
        $gid = $request->input('g');
        $pid = $request->user()->profile_id;
        $group = Group::findOrFail($gid);
        abort_if(! $group->isMember($pid), 404);

        $res = GroupMember::whereGroupId($gid)
            ->join('profiles', 'group_members.profile_id', '=', 'profiles.id')
            ->where('profiles.username', 'like', "%{$q}%")
            ->take(10)
            ->get()
            ->map(function ($gm) use ($gid) {
                $a = AccountService::get($gm->profile_id);

                return [
                    'username' => $a['username'],
                    'url' => url("/groups/{$gid}/user/{$a['id']}?rf=group_search"),
                ];
            });

        return $res;
    }

    public function searchAddRecent(Request $request): int
    {
        $this->validate($request, [
            'q' => 'required|min:2|max:40',
            'g' => 'required',
        ]);
        $q = $request->input('q');
        $gid = $request->input('g');
        $pid = $request->user()->profile_id;
        $group = Group::findOrFail($gid);
        abort_if(! $group->isMember($pid), 404);

        $key = 'groups:search:recent:'.$gid.':pid:'.$pid;
        $ttl = now()->addDays(14);
        $res = Cache::get($key);
        if (! $res) {
            $val = json_encode([$q]);
        } else {
            $ex = collect(json_decode($res))
                ->prepend($q)
                ->unique('value')
                ->slice(0, 3)
                ->values()
                ->all();
            $val = json_encode($ex);
        }
        Cache::put($key, $val, $ttl);

        return 200;
    }

    public function searchGetRecent(Request $request)
    {
        $gid = $request->input('g');
        $pid = $request->user()->profile_id;
        $group = Group::findOrFail($gid);
        abort_if(! $group->isMember($pid), 404);
        $key = 'groups:search:recent:'.$gid.':pid:'.$pid;

        return Cache::get($key);
    }
}
