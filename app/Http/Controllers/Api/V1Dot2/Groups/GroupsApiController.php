<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupLike;
use App\Models\GroupPost;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Groups\GroupApiService;
use App\Services\GroupService;
use App\Services\PublicContentService;
use App\Services\UserFilterService;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

abstract class GroupsApiController extends Controller
{
    protected function viewer(Request $request, string $scope = 'read'): User
    {
        abort_unless(config_cache('groups.enabled'), 404);

        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }

    protected function optionalViewer(Request $request): ?User
    {
        abort_unless(config_cache('groups.enabled'), 404);

        $user = $request->user() ?? Auth::guard('api')->user();

        if (! $user instanceof User || ! $user->profile_id || $user->status) {
            abort_if(PublicContentService::restricted(), 403, 'This server requires an account');

            return null;
        }

        if ($user->token() && ! $user->tokenCan('read')) {
            abort(403, 'Missing required scope: read');
        }

        return $user;
    }

    protected function visibleTo(int|string $id, ?User $user): Group
    {
        return $user ? $this->viewable($id, $user) : $this->findGroup($id);
    }

    protected function readableBy(int|string $id, ?User $user): Group
    {
        if ($user) {
            return $this->readable($id, $user);
        }

        $group = $this->findGroup($id);

        abort_if((bool) $group->is_private, 403, 'Join this group to see what members share.');
        abort_if(GroupApiService::signedInOnly($group), 403, 'Log in to see this group.');

        return $group;
    }

    protected function canSeeMembers(Group $group, ?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (! GroupApiService::membersHidden($group)) {
            return true;
        }

        return $this->canModerate($group, $user);
    }

    protected function findGroup($id): Group
    {
        abort_unless(is_numeric($id), 404, 'Record not found');

        $group = Group::whereNull('status')->find($id);

        abort_unless($group, 404, 'Record not found');

        return $group;
    }

    protected function viewable($id, User $user): Group
    {
        $group = $this->findGroup($id);

        abort_if(GroupService::isBlocked($group->id, $user->profile_id), 404, 'Record not found');

        return $group;
    }

    protected function readable($id, User $user): Group
    {
        $group = $this->viewable($id, $user);

        abort_if(
            $group->is_private && ! GroupService::isMember($group->id, $user->profile_id) && ! $user->is_admin,
            403,
            'Join this group to see what members share.'
        );

        return $group;
    }

    protected function joined($id, User $user): Group
    {
        $group = $this->viewable($id, $user);

        abort_unless(GroupService::isMember($group->id, $user->profile_id), 403, 'Join this group first.');

        return $group;
    }

    protected function interactable($id, User $user): Group
    {
        $group = $this->viewable($id, $user);

        abort_unless(
            GroupService::isMember($group->id, $user->profile_id) || GroupApiService::opensInteractions($group),
            403,
            'Join this group first.'
        );

        return $group;
    }

    protected function findPost(Group $group, $postId): GroupPost
    {
        abort_unless(is_numeric($postId), 404, 'Record not found');

        $post = GroupPost::whereGroupId($group->id)->whereIn('type', GroupApiService::POST_TYPES)->find($postId);

        abort_unless($post, 404, 'Record not found');

        return $post;
    }

    protected function role(Group $group, User $user): ?string
    {
        return GroupService::isMember($group->id, $user->profile_id) ? $group->selfRole($user->profile_id) : null;
    }

    protected function canModerate(Group $group, User $user): bool
    {
        return $user->is_admin || in_array($this->role($group, $user), GroupApiService::MODERATOR_ROLES, true);
    }

    protected function canManage(Group $group, User $user): bool
    {
        return in_array($this->role($group, $user), GroupApiService::ADMIN_ROLES, true);
    }

    protected function validatePage(Request $request, array $extra = []): void
    {
        $this->validate($request, array_merge([
            'limit' => 'sometimes|integer|min:1|max:40',
            'cursor' => 'sometimes|nullable|string',
        ], $extra));
    }

    protected function limit(Request $request, int $default = 20): int
    {
        return (int) $request->input('limit', $default);
    }

    /**
     * @return array<int, mixed>
     */
    protected function filtered(?User $user): array
    {
        return $user ? UserFilterService::filters((int) $user->profile_id) : [];
    }

    protected function invalid(string $field, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);
    }

    protected function respond(array $data, ?string $next): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => [
                'next_cursor' => $next,
            ],
        ]);
    }

    protected function cursor(CursorPaginator $page): ?string
    {
        return $page->nextCursor()?->encode();
    }

    /**
     * @param  Builder<GroupLike>  $likes
     */
    protected function likers(Request $request, Group $group, User $user, Builder $likes): JsonResponse
    {
        abort_unless($this->canSeeMembers($group, $user), 403, 'The admins keep the member list private.');

        $this->validatePage($request);
        $filtered = $this->filtered($user);

        $page = $likes
            ->where('group_id', $group->id)
            ->when($filtered, fn ($query) => $query->whereNotIn('profile_id', $filtered))
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 40));

        $data = collect($page->items())
            ->map(fn (GroupLike $like) => AccountService::get($like->profile_id, true))
            ->filter()
            ->values()
            ->all();

        return $this->respond($data, $this->cursor($page));
    }
}
