<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Circle;
use App\Models\CircleProfile;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\User;
use App\Services\BookmarkService;
use App\Services\CircleService;
use App\Services\LikeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CirclesController extends Controller
{
    private const DEFAULT_LIMIT = 20;

    private const MAX_LIMIT = 40;

    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $pid = (int) $user->profile_id;

        $circles = Circle::query()
            ->where('profile_id', $pid)
            ->whereNull('remote_url')
            ->orderByDesc('id')
            ->limit(CircleService::MAX_OWNED)
            ->get();

        return $this->json($circles->map(fn (Circle $circle) => CircleService::presentCircle($circle, $pid))->all());
    }

    public function memberships(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $pid = (int) $user->profile_id;

        $ids = CircleProfile::query()
            ->where('profile_id', $pid)
            ->orderByDesc('id')
            ->limit(100)
            ->pluck('circle_id');

        $circles = Circle::query()->whereIn('id', $ids)->orderByDesc('id')->get();

        return $this->json($circles->map(fn (Circle $circle) => CircleService::presentCircle($circle, $pid))->all());
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $this->validate($request, [
            'name' => 'required|string|min:1|max:'.CircleService::NAME_MAX,
            'account_ids' => 'sometimes|array|max:'.Circle::MAX_MEMBERS,
            'account_ids.*' => 'integer|min:1',
        ]);

        $owned = Circle::query()->where('profile_id', $user->profile_id)->whereNull('remote_url')->count();

        abort_if($owned >= CircleService::MAX_OWNED, 422, 'You have made as many circles as you can.');

        $name = trim((string) $request->input('name'));

        abort_if($name === '', 422, 'Give your circle a name.');

        $circle = CircleService::create($user->profile, $name);
        $skipped = $this->addAccounts($circle, (array) $request->input('account_ids', []));

        return $this->json([
            ...CircleService::presentCircle($circle->fresh(), (int) $user->profile_id),
            'skipped' => $skipped,
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'read');

        return $this->json(CircleService::presentCircle($this->visible($id, (int) $user->profile_id), (int) $user->profile_id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $this->validate($request, [
            'name' => 'required|string|min:1|max:'.CircleService::NAME_MAX,
        ]);

        $name = trim((string) $request->input('name'));

        abort_if($name === '', 422, 'Give your circle a name.');

        $circle = CircleService::rename($this->owned($id, (int) $user->profile_id), $name);

        return $this->json(CircleService::presentCircle($circle, (int) $user->profile_id));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        CircleService::destroy($this->owned($id, (int) $user->profile_id));

        return $this->json(['deleted' => true]);
    }

    public function members(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'read');

        return $this->json(CircleService::members($this->visible($id, (int) $user->profile_id)));
    }

    public function addMembers(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $this->validate($request, [
            'account_ids' => 'required|array|min:1|max:'.Circle::MAX_MEMBERS,
            'account_ids.*' => 'integer|min:1',
        ]);

        $circle = $this->owned($id, (int) $user->profile_id);
        $skipped = $this->addAccounts($circle, (array) $request->input('account_ids'));

        return $this->json([
            ...CircleService::presentCircle($circle->fresh(), (int) $user->profile_id),
            'skipped' => $skipped,
        ]);
    }

    public function removeMember(Request $request, string $id, string $accountId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $circle = $this->owned($id, (int) $user->profile_id);
        $member = ctype_digit($accountId) ? Profile::query()->find((int) $accountId) : null;

        abort_unless($member && CircleService::isMember($circle->id, $member->id), 404, 'Record not found');

        CircleService::removeMember($circle, $member);

        return $this->json(CircleService::presentCircle($circle->fresh(), (int) $user->profile_id));
    }

    public function leave(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $circle = $this->membership($id, (int) $user->profile_id);

        CircleService::leave($circle, $user->profile);

        return $this->json(['left' => true]);
    }

    public function mute(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $circle = $this->membership($id, (int) $user->profile_id);

        CircleService::mute($circle, $user->profile, true);

        return $this->json(CircleService::presentCircle($circle, (int) $user->profile_id));
    }

    public function unmute(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $circle = $this->membership($id, (int) $user->profile_id);

        CircleService::mute($circle, $user->profile, false);

        return $this->json(CircleService::presentCircle($circle, (int) $user->profile_id));
    }

    public function eligibility(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'read');

        $this->validate($request, [
            'account_ids' => 'required|array|min:1|max:40',
            'account_ids.*' => 'integer|min:1',
        ]);

        $profiles = Profile::query()->whereIn('id', (array) $request->input('account_ids'))->get()->keyBy('id');
        $result = [];

        foreach ((array) $request->input('account_ids') as $accountId) {
            $profile = $profiles->get((int) $accountId);
            $result[(string) $accountId] = $profile !== null
                && (int) $profile->id !== (int) $user->profile_id
                && CircleService::eligible($profile)
                && ! CircleService::blockedBetween((int) $user->profile_id, (int) $profile->id);
        }

        return $this->json($result);
    }

    public function timeline(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $pid = (int) $user->profile_id;

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:'.self::MAX_LIMIT,
            'max_id' => 'sometimes|integer|min:1',
        ]);

        $circle = $this->visible($id, $pid);
        $limit = (int) $request->input('limit', self::DEFAULT_LIMIT);
        $mastodon = ! $request->has('_pe');

        $ids = GatedConversation::query()
            ->where('circle_id', $circle->id)
            ->when($request->filled('max_id'), fn ($query) => $query->where('status_id', '<', (int) $request->input('max_id')))
            ->orderByDesc('status_id')
            ->limit($limit + 1)
            ->pluck('status_id');

        $more = $ids->count() > $limit;
        $ids = $ids->take($limit);

        $statuses = $ids
            ->map(function ($statusId) use ($pid, $mastodon) {
                $status = CircleService::viewable($statusId, $pid, $mastodon);

                if (! $status) {
                    return null;
                }

                $status['favourited'] = LikeService::liked($pid, $status['id']);
                $status['bookmarked'] = BookmarkService::get($pid, $status['id']);
                $status['reblogged'] = false;

                return $status;
            })
            ->filter()
            ->values()
            ->all();

        $headers = [];

        if ($more && $ids->isNotEmpty()) {
            $next = url("/api/v1.2/timelines/circle/{$circle->id}").'?'.http_build_query(array_filter([
                'limit' => $limit,
                'max_id' => (string) $ids->last(),
                '_pe' => $mastodon ? null : 1,
            ]));
            $headers['Link'] = '<'.$next.'>; rel="next"';
        }

        return $this->json($statuses, $headers);
    }

    private function addAccounts(Circle $circle, array $accountIds): array
    {
        $skipped = [];
        $profiles = Profile::query()->whereIn('id', array_map('intval', $accountIds))->get()->keyBy('id');

        foreach ($accountIds as $accountId) {
            $profile = $profiles->get((int) $accountId);

            if (! $profile || ! CircleService::add($circle, $profile)) {
                $skipped[] = (string) $accountId;
            }
        }

        return $skipped;
    }

    private function owned(string $id, int $pid): Circle
    {
        abort_unless(ctype_digit($id), 404, 'Record not found');

        return Circle::query()
            ->whereKey((int) $id)
            ->where('profile_id', $pid)
            ->whereNull('remote_url')
            ->firstOrFail();
    }

    private function visible(string $id, int $pid): Circle
    {
        abort_unless(ctype_digit($id), 404, 'Record not found');

        $circle = Circle::query()->find((int) $id);

        abort_unless($circle && ((int) $circle->profile_id === $pid || CircleService::isMember($circle->id, $pid)), 404, 'Record not found');

        return $circle;
    }

    private function membership(string $id, int $pid): Circle
    {
        abort_unless(ctype_digit($id), 404, 'Record not found');

        $circle = Circle::query()->find((int) $id);

        abort_unless($circle && CircleService::isMember($circle->id, $pid), 404, 'Record not found');

        return $circle;
    }

    private function viewer(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);
        abort_unless(CircleService::enabled(), 404, 'Circles are not available on this server.');

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }

    private function json(array $data, array $headers = []): JsonResponse
    {
        return response()->json($data, 200, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
