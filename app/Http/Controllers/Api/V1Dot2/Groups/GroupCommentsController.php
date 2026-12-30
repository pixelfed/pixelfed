<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Jobs\GroupsPipeline\GroupMentionLookupPipeline;
use App\Jobs\GroupsPipeline\ImageS3UploadPipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupLike;
use App\Models\GroupMedia;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupEditService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupRichTextService;
use App\Services\GroupService;
use App\Services\Klipy\KlipyMedia;
use App\Services\Klipy\KlipyService;
use App\Services\Media\AltTextPolicy;
use App\Services\PostLanguageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class GroupCommentsController extends GroupsApiController
{
    const MAX_LENGTH = 1500;

    const MAX_SPOILER = 140;

    const SORTS = ['top', 'newest', 'oldest'];

    const MENTION_LIMIT = 8;

    const MENTION_SCAN = 5000;

    public function index(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $post = $this->findPost($group, $postId);

        $this->validatePage($request, [
            'parent' => 'sometimes|nullable|integer|min:1',
            'sort' => 'sometimes|in:'.implode(',', self::SORTS),
        ]);

        $filtered = $this->filtered($user);
        $parent = $request->input('parent');
        $sort = $parent ? 'oldest' : (string) $request->input('sort', 'oldest');

        $page = GroupComment::whereGroupId($group->id)
            ->whereStatusId($post->id)
            ->when(
                $parent,
                fn ($q) => $q->whereInReplyToId($parent),
                fn ($q) => $q->whereNull('in_reply_to_id')
            )
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->when($sort === 'top', fn ($q) => $q->orderByDesc('likes_count')->orderBy('created_at')->orderBy('id'))
            ->when($sort === 'newest', fn ($q) => $q->orderByDesc('created_at')->orderByDesc('id'))
            ->when($sort === 'oldest', fn ($q) => $q->orderBy('created_at')->orderBy('id'))
            ->cursorPaginate($this->limit($request, 20));

        return $this->respond(GroupApiService::comments($page->items(), $user ? (int) $user->profile_id : null), $this->cursor($page));
    }

    public function store(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->interactable($id, $user);
        $post = $this->findPost($group, $postId);
        $pid = (int) $user->profile_id;

        abort_unless(GroupService::canComment($group->id, $pid), 403, 'You cannot comment in this group right now.');
        abort_if($post->comments_disabled, 422, 'Comments are turned off for this post.');

        $this->validate($request, [
            'content' => 'sometimes|nullable|string|max:'.self::MAX_LENGTH,
            'in_reply_to_id' => 'sometimes|nullable|integer|min:1',
            'sensitive' => 'sometimes|boolean',
            'spoiler_text' => 'sometimes|nullable|string|max:'.self::MAX_SPOILER,
            'media' => 'sometimes|image|mimes:'.GroupPostsController::MIMES.'|max:'.(int) config_cache('pixelfed.max_photo_size'),
            'alt' => 'sometimes|nullable|string|max:'.(int) config_cache('pixelfed.max_altext_length'),
            'klipy' => 'sometimes|nullable',
            'language' => PostLanguageService::INPUT_RULE,
        ]);

        $content = trim((string) $request->input('content', ''));
        $file = $request->file('media');
        $file = $file instanceof UploadedFile ? $file : null;
        $gif = KlipyService::requested($request);
        $spoiler = trim(strip_tags((string) $request->input('spoiler_text', '')));

        abort_if($content === '' && ! $file && ! $gif, 422, 'Write a comment or add a photo.');
        abort_if($file && $gif, 422, 'Add a photo or a GIF, not both.');
        abort_if($file && ! AltTextPolicy::described($request->input('alt')) && AltTextPolicy::required($user), 422, AltTextPolicy::MESSAGE);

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
        $comment->rendered = GroupRichTextService::rendered($group, $content);
        $comment->visibility = 'public';
        $comment->type = $file || $gif ? 'photo' : 'text';
        $comment->is_nsfw = (int) ($request->boolean('sensitive') || $spoiler !== '');
        $comment->cw_summary = $spoiler !== '' ? $spoiler : null;
        $comment->language = $content === '' ? null : PostLanguageService::forInput($request->input('language'), $user);
        $comment->local = true;
        $comment->save();

        if ($file || $gif) {
            $media = $file ? $this->storeMedia($group, $comment, $file, $request->input('alt')) : KlipyMedia::createForGroup($group, $comment, $gif, $request->input('alt'));
            GroupMediaService::delComment((int) $comment->id);
            $comment->media_ids = (string) json_encode([(string) $media->id]);
            $comment->saveQuietly();
        }

        GroupContentService::recount($group, $post, $parent);
        GroupFederationService::commentCreated($group, $comment);

        GroupNotificationService::commented($group, $post, $comment, $parent, GroupRichTextService::render($group, $content)['mentions']);
        GroupMentionLookupPipeline::queueFor(GroupMentionLookupPipeline::COMMENT, (int) $comment->id, $content);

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

    public function mentions(Request $request, int|string $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->interactable($id, $user);

        $this->validate($request, [
            'q' => 'required|string|min:1|max:60',
            'post' => 'sometimes|nullable|integer|min:1',
        ]);

        $term = strtolower(ltrim(trim((string) $request->input('q')), '@'));
        $pid = (int) $user->profile_id;
        $found = [];

        if ($term === '') {
            return response()->json([]);
        }

        if ($request->filled('post')) {
            $post = $this->findPost($group, $request->input('post'));
            $participants = GroupComment::whereGroupId($group->id)
                ->whereStatusId($post->id)
                ->orderByDesc('id')
                ->limit(200)
                ->pluck('profile_id')
                ->prepend($post->profile_id)
                ->unique();

            foreach ($participants as $participant) {
                $account = AccountService::get($participant, true);

                if ($this->mentionMatches($account, $term) && (int) $participant !== $pid) {
                    $found[(string) $account['id']] = $account;
                }

                if (count($found) >= self::MENTION_LIMIT) {
                    break;
                }
            }
        }

        if (count($found) < self::MENTION_LIMIT && $this->canSeeMembers($group, $user)) {
            foreach ($this->memberIds($group, $term, $pid) as $memberId) {
                $account = AccountService::get($memberId, true);

                if ($this->mentionMatches($account, $term)) {
                    $found[(string) $account['id']] = $account;
                }

                if (count($found) >= self::MENTION_LIMIT) {
                    break;
                }
            }
        }

        return response()->json(array_values($found));
    }

    public function update(Request $request, $id, $commentId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->interactable($id, $user);
        $comment = $this->findComment($group, $commentId);
        $pid = (int) $user->profile_id;

        abort_unless((int) $comment->profile_id === $pid, 403, 'You can only edit your own comments.');
        abort_unless(GroupService::canComment($group->id, $pid), 403, 'You cannot comment in this group right now.');
        abort_if(GroupEditService::count(GroupEditService::COMMENT, $comment->id) >= GroupEditService::LIMIT, 422, "This comment can't be edited again.");

        $this->validate($request, [
            'content' => 'sometimes|nullable|string|max:'.self::MAX_LENGTH,
            'sensitive' => 'sometimes|boolean',
            'spoiler_text' => 'sometimes|nullable|string|max:'.self::MAX_SPOILER,
            'alt' => 'sometimes|nullable|string|max:'.(int) config_cache('pixelfed.max_altext_length'),
        ]);

        $content = trim((string) $request->input('content', ''));
        $media = $comment->type === 'photo'
            ? GroupMedia::query()->where('status_id', $comment->id)->where('is_comment', true)->orderBy('order')->first()
            : null;

        abort_if($content === '' && ! $media, 422, 'Write a comment or add a photo.');

        $before = GroupEditService::snapshot($comment);
        $spoiler = trim(strip_tags((string) $request->input('spoiler_text', '')));
        $sensitive = $request->has('sensitive') || $request->has('spoiler_text')
            ? $request->boolean('sensitive') || $spoiler !== ''
            : (bool) $comment->is_nsfw;
        $spoiler = $request->has('spoiler_text') ? $spoiler : (string) $comment->cw_summary;
        $alt = $request->has('alt') ? trim(strip_tags((string) $request->input('alt', ''))) : (string) $media?->cw_summary;

        abort_if($media && $media->provider === null && ! AltTextPolicy::described($alt) && AltTextPolicy::required($user), 422, AltTextPolicy::MESSAGE);

        $comment->caption = e($content);
        $comment->rendered = GroupRichTextService::rendered($group, $content);
        $comment->is_nsfw = (int) $sensitive;
        $comment->cw_summary = $sensitive && $spoiler !== '' ? $spoiler : null;

        $after = [
            'caption' => $comment->caption,
            'title' => null,
            'spoiler_text' => $comment->cw_summary,
            'is_nsfw' => $sensitive,
            'media' => $media ? [['id' => (string) $media->id, 'description' => $alt !== '' ? $alt : null]] : [],
        ];

        if ($after === array_merge($before, ['caption' => (string) $before['caption']])) {
            return $this->present($comment->fresh() ?? $comment, $pid);
        }

        if ($media) {
            $media->cw_summary = $alt !== '' ? $alt : null;
            $media->save();
            GroupMediaService::delComment((int) $comment->id);
        }

        $comment->edited_at = now();
        $comment->save();

        GroupEditService::record(GroupEditService::COMMENT, $comment, $before, GroupEditService::snapshot($comment));
        GroupService::log($group->id, $pid, 'group:comment:edited', ['status_id' => $comment->id], GroupComment::class, $comment->id);
        GroupFederationService::commentUpdated($group, $comment);
        GroupMentionLookupPipeline::queueFor(GroupMentionLookupPipeline::COMMENT, (int) $comment->id, $content);

        return $this->present($comment, $pid);
    }

    public function show(Request $request, $id, $commentId): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $comment = $this->findComment($group, $commentId);
        $this->findPost($group, $comment->status_id);

        abort_if(in_array((int) $comment->profile_id, array_map('intval', $this->filtered($user)), true), 404, 'Record not found');

        $item = GroupApiService::comments([$comment], $user ? (int) $user->profile_id : null)[0] ?? null;

        abort_unless($item, 404, 'Record not found');

        return response()->json($item);
    }

    public function history(Request $request, $id, $commentId): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $comment = $this->findComment($group, $commentId);

        return response()->json(GroupEditService::history(GroupEditService::COMMENT, $comment->id));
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
        GroupFederationService::commentDeleted($group, $comment, (int) $user->profile_id);

        return response()->json(['id' => (string) $comment->id, 'deleted' => true]);
    }

    public function likes(Request $request, $id, $commentId): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->readable($id, $user);
        $comment = $this->findComment($group, $commentId);

        return $this->likers($request, $group, $user, GroupLike::query()->where('comment_id', $comment->id));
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
            GroupNotificationService::commentLiked($comment, $pid);
            GroupFederationService::liked($group, $like);
        }

        return $this->likeState($comment, true);
    }

    public function unlike(Request $request, $id, $commentId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        [$group, $comment] = $this->interactive($user, $id, $commentId);

        $likes = GroupLike::whereGroupId($group->id)
            ->whereProfileId($user->profile_id)
            ->whereCommentId($comment->id)
            ->get();

        $deleted = GroupLike::query()->whereKey($likes->modelKeys())->delete();

        if ($deleted) {
            GroupComment::whereKey($comment->id)->where('likes_count', '>', 0)->decrement('likes_count');
            GroupNotificationService::unliked((int) $comment->id, (int) $user->profile_id, 'group:comment:like');
            $likes->each(fn (GroupLike $like) => GroupFederationService::unliked($group, $like));
        }

        return $this->likeState($comment, false);
    }

    protected function interactive(User $user, $id, $commentId): array
    {
        $group = $this->interactable($id, $user);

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

    protected function present(GroupComment $comment, int $pid): JsonResponse
    {
        $liked = GroupLike::whereProfileId($pid)->whereCommentId($comment->id)->exists();
        $roles = GroupApiService::commentRoles([$comment]);

        return response()->json(GroupApiService::comment($comment, $liked, $roles[$comment->group_id.':'.$comment->profile_id] ?? null));
    }

    protected function findComment(Group $group, $commentId): GroupComment
    {
        abort_unless(is_numeric($commentId), 404, 'Record not found');

        $comment = GroupComment::whereGroupId($group->id)->find($commentId);

        abort_unless($comment, 404, 'Record not found');

        return $comment;
    }

    protected function storeMedia(Group $group, GroupComment $comment, UploadedFile $file, mixed $alt): GroupMedia
    {
        $path = $file->storePublicly(GroupMediaService::path($group->id, $comment->profile_id, $comment->id));
        abort_if($path === false, 500, 'The photo could not be saved.');
        $alt = is_string($alt) ? trim(strip_tags($alt)) : '';

        $media = new GroupMedia;
        $media->group_id = $group->id;
        $media->status_id = $comment->id;
        $media->profile_id = (int) $comment->profile_id;
        $media->media_path = (string) $path;
        $media->size = $file->getSize();
        $media->mime = $file->getMimeType();
        $media->order = 1;
        $media->is_comment = 1;
        $media->cw_summary = $alt !== '' ? $alt : null;
        $media->save();

        GroupMediaService::prepare($media);
        ImageS3UploadPipeline::dispatchSync($media);
        GroupMediaService::delComment((int) $comment->id);

        return $media;
    }

    /**
     * @param  array<string, mixed>|null  $account
     */
    protected function mentionMatches(?array $account, string $term): bool
    {
        if (! is_array($account) || ! isset($account['id'])) {
            return false;
        }

        $username = strtolower((string) ($account['username'] ?? ''));
        $acct = strtolower((string) ($account['acct'] ?? ''));

        return str_starts_with($username, $term) || str_starts_with($acct, $term);
    }

    /**
     * @return list<int>
     */
    protected function memberIds(Group $group, string $term, int $exclude): array
    {
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $large = (int) (GroupApiService::group($group->id)['member_count'] ?? 0) > self::MENTION_SCAN;

        $query = DB::table('group_members')
            ->join('profiles', 'profiles.id', '=', 'group_members.profile_id')
            ->where('group_members.group_id', $group->id)
            ->where('group_members.join_request', false)
            ->where('group_members.profile_id', '!=', $exclude)
            ->whereNull('profiles.deleted_at')
            ->whereNull('profiles.status')
            ->where(fn ($q) => $q->where('profiles.username', 'like', $like)->orWhere('profiles.username', 'like', '@'.$like));

        if ($large) {
            $query->orderBy('profiles.username');
        } else {
            $query->orderByDesc('group_members.id');
        }

        return array_values($query->limit(self::MENTION_LIMIT * 2)->pluck('group_members.profile_id')->map(fn ($id): int => (int) $id)->all());
    }
}
