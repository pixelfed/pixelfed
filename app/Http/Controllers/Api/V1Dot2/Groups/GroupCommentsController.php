<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupLike;
use App\Models\User;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupNotificationService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupCommentsController extends GroupsApiController
{
    const MAX_LENGTH = 1500;

    public function index(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $post = $this->findPost($group, $postId);

        $this->validatePage($request, [
            'parent' => 'sometimes|nullable|integer|min:1',
        ]);

        $filtered = $this->filtered($user);
        $parent = $request->input('parent');

        $page = GroupComment::whereGroupId($group->id)
            ->whereStatusId($post->id)
            ->when(
                $parent,
                fn ($q) => $q->whereInReplyToId($parent),
                fn ($q) => $q->whereNull('in_reply_to_id')
            )
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->orderBy('id')
            ->cursorPaginate($this->limit($request, 20));

        return $this->respond(GroupApiService::comments($page->items(), $user ? (int) $user->profile_id : null), $this->cursor($page));
    }

    public function store(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);
        $post = $this->findPost($group, $postId);
        $pid = (int) $user->profile_id;

        abort_unless(GroupService::canComment($group->id, $pid), 403, 'You cannot comment in this group right now.');
        abort_if($post->comments_disabled, 422, 'Comments are turned off for this post.');

        $this->validate($request, [
            'content' => 'required|string|min:1|max:'.self::MAX_LENGTH,
            'in_reply_to_id' => 'sometimes|nullable|integer|min:1',
        ]);

        $content = trim((string) $request->input('content'));
        abort_if($content === '', 422, 'Write a comment first.');

        $parent = null;

        if ($request->filled('in_reply_to_id')) {
            $parent = GroupComment::whereGroupId($group->id)
                ->whereStatusId($post->id)
                ->find($request->input('in_reply_to_id'));

            abort_unless($parent, 422, 'That comment is no longer available.');

            if ($parent->in_reply_to_id) {
                $parent = GroupComment::whereGroupId($group->id)->find($parent->in_reply_to_id) ?? $parent;
            }
        }

        $comment = new GroupComment;
        $comment->group_id = $group->id;
        $comment->profile_id = $pid;
        $comment->status_id = $post->id;
        $comment->in_reply_to_id = $parent?->id;
        $comment->caption = e($content);
        $comment->visibility = 'public';
        $comment->type = 'text';
        $comment->is_nsfw = false;
        $comment->local = true;
        $comment->save();

        GroupContentService::recount($group, $post, $parent);

        if ($parent) {
            GroupNotificationService::notify((int) $parent->profile_id, $pid, 'group:reply', (int) $comment->id, GroupComment::class);
        }

        if (! $parent || (int) $parent->profile_id !== (int) $post->profile_id) {
            GroupNotificationService::notify((int) $post->profile_id, $pid, 'group:comment', (int) $comment->id, GroupComment::class);
        }

        GroupService::log(
            $group->id,
            $pid,
            'group:comment:created',
            [
                'type' => 'group:post:comment',
                'status_id' => $comment->id,
            ],
            GroupComment::class,
            $comment->id
        );

        return response()->json(GroupApiService::comment($comment, false), 201);
    }

    public function destroy(Request $request, $id, $commentId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->findGroup($id);
        $comment = $this->findComment($group, $commentId);

        abort_unless(
            (int) $comment->profile_id === (int) $user->profile_id || $this->canModerate($group, $user),
            403,
            'You cannot delete this comment.'
        );

        GroupContentService::deleteComment($group, $comment, (int) $user->profile_id);

        return response()->json(['id' => (string) $comment->id, 'deleted' => true]);
    }

    public function like(Request $request, $id, $commentId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        [$group, $comment] = $this->interactive($user, $id, $commentId);
        $pid = (int) $user->profile_id;

        $like = GroupLike::firstOrCreate([
            'group_id' => $group->id,
            'profile_id' => $pid,
            'comment_id' => $comment->id,
        ]);

        if ($like->wasRecentlyCreated) {
            GroupComment::whereKey($comment->id)->increment('likes_count');
            GroupService::log($group->id, $pid, 'group:comment:like', null, GroupLike::class, $like->id);
        }

        return $this->likeState($comment, true);
    }

    public function unlike(Request $request, $id, $commentId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        [$group, $comment] = $this->interactive($user, $id, $commentId);

        $deleted = GroupLike::whereGroupId($group->id)
            ->whereProfileId($user->profile_id)
            ->whereCommentId($comment->id)
            ->delete();

        if ($deleted) {
            GroupComment::whereKey($comment->id)->where('likes_count', '>', 0)->decrement('likes_count');
        }

        return $this->likeState($comment, false);
    }

    protected function interactive(User $user, $id, $commentId): array
    {
        $group = $this->joined($id, $user);

        abort_unless(GroupService::canLike($group->id, $user->profile_id), 403, 'You cannot like comments in this group right now.');

        return [$group, $this->findComment($group, $commentId)];
    }

    protected function likeState(GroupComment $comment, bool $liked): JsonResponse
    {
        return response()->json([
            'id' => (string) $comment->id,
            'favourited' => $liked,
            'favourites_count' => (int) GroupComment::whereKey($comment->id)->value('likes_count'),
        ]);
    }

    protected function findComment(Group $group, $commentId): GroupComment
    {
        abort_unless(is_numeric($commentId), 404, 'Record not found');

        $comment = GroupComment::whereGroupId($group->id)->find($commentId);

        abort_unless($comment, 404, 'Record not found');

        return $comment;
    }
}
