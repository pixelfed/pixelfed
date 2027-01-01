<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Jobs\GroupsPipeline\GroupMentionLookupPipeline;
use App\Jobs\GroupsPipeline\ImageS3UploadPipeline;
use App\Jobs\GroupsPipeline\NewPostPipeline;
use App\Jobs\GroupsPipeline\RemoteRepliesPipeline;
use App\Jobs\GroupsPipeline\VideoConvertPipeline;
use App\Models\Group;
use App\Models\GroupHashtag;
use App\Models\GroupLike;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Models\GroupPostHashtag;
use App\Models\User;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupCameraService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupDraftPreviewService;
use App\Services\Groups\GroupEditService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupFeedService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupModerationService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPollService;
use App\Services\Groups\GroupPostSearchService;
use App\Services\Groups\GroupRemoteService;
use App\Services\Groups\GroupRichTextService;
use App\Services\Groups\GroupSeenService;
use App\Services\Groups\GroupsLikeService;
use App\Services\Groups\GroupVideoService;
use App\Services\GroupService;
use App\Services\Klipy\KlipyMedia;
use App\Services\Klipy\KlipyService;
use App\Services\Media\AltTextPolicy;
use App\Services\PostLanguageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class GroupPostsController extends GroupsApiController
{
    const MAX_MEDIA = 4;

    const MIMES = 'jpeg,png,gif,webp';

    const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    const TITLE_LENGTH = 200;

    public function index(Request $request, $id): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $this->validatePage($request);

        if ($user && ! $request->filled('cursor')) {
            GroupSeenService::mark((int) $group->id, (int) $user->profile_id);
        }

        $filtered = $this->filtered($user);

        $page = GroupPost::whereGroupId($group->id)
            ->whereIn('type', GroupApiService::POST_TYPES)
            ->whereNull('pinned_at')
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 10));

        return $this->respond(GroupApiService::posts($page->items(), $user ? (int) $user->profile_id : null), $this->cursor($page));
    }

    public function pinned(Request $request, $id): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $filtered = $this->filtered($user);

        $posts = GroupModerationService::pinned($group)
            ->reject(fn (GroupPost $post) => in_array($post->profile_id, $filtered))
            ->values();

        return response()->json(GroupApiService::posts($posts, $user ? (int) $user->profile_id : null));
    }

    public function pin(Request $request, $id, $postId): JsonResponse
    {
        [$user, $group, $post] = $this->moderating($request, $id, $postId);

        abort_unless(
            GroupModerationService::pin($group, $post, (int) $user->profile_id),
            422,
            'You can pin up to '.GroupModerationService::MAX_PINS.' posts. Unpin one first.'
        );

        if ($post->wasChanged('pinned_at')) {
            GroupFederationService::pinned($group, $post, (int) $user->profile_id, true);
            GroupNotificationService::pinned($post, (int) $user->profile_id);
        }

        return $this->moderationState($post, (int) $user->profile_id);
    }

    public function unpin(Request $request, $id, $postId): JsonResponse
    {
        [$user, $group, $post] = $this->moderating($request, $id, $postId);

        if (GroupModerationService::unpin($group, $post, (int) $user->profile_id)) {
            GroupFederationService::pinned($group, $post, (int) $user->profile_id, false);
            GroupNotificationService::unpinned($post);
        }

        return $this->moderationState($post, (int) $user->profile_id);
    }

    public function lock(Request $request, $id, $postId): JsonResponse
    {
        [$user, $group, $post] = $this->moderating($request, $id, $postId);

        if (GroupModerationService::lock($group, $post, (int) $user->profile_id, true)) {
            GroupFederationService::locked($group, $post, (int) $user->profile_id, true);
        }

        return $this->moderationState($post, (int) $user->profile_id);
    }

    public function unlock(Request $request, $id, $postId): JsonResponse
    {
        [$user, $group, $post] = $this->moderating($request, $id, $postId);

        if (GroupModerationService::lock($group, $post, (int) $user->profile_id, false)) {
            GroupFederationService::locked($group, $post, (int) $user->profile_id, false);
        }

        return $this->moderationState($post, (int) $user->profile_id);
    }

    public function media(Request $request, $id): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $this->validatePage($request);

        $filtered = $this->filtered($user);

        $page = GroupPost::whereGroupId($group->id)
            ->whereType('photo')
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('group_media')
                ->whereColumn('group_media.status_id', 'group_posts.id')
                ->where('group_media.is_comment', 0)
                ->whereNotNull('group_media.provider'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 24));

        return $this->respond(GroupApiService::posts($page->items(), $user ? (int) $user->profile_id : null), $this->cursor($page));
    }

    public function topic(Request $request, $id, $tag): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $this->validatePage($request);

        $hashtag = GroupHashtag::whereName($tag)->whereBanned(false)->first();

        if (! $hashtag) {
            return $this->respond([], null);
        }

        $filtered = $this->filtered($user);

        $page = GroupPost::whereGroupId($group->id)
            ->whereIn('type', GroupApiService::POST_TYPES)
            ->whereIn(
                'id',
                GroupPostHashtag::select('status_id')->whereGroupId($group->id)->whereHashtagId($hashtag->id)
            )
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 10));

        return $this->respond(GroupApiService::posts($page->items(), $user ? (int) $user->profile_id : null), $this->cursor($page));
    }

    public function search(Request $request, $id): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $this->validatePage($request, [
            'q' => 'required|string|max:'.GroupPostSearchService::MAX_QUERY,
            'sort' => 'sometimes|string|in:'.implode(',', GroupPostSearchService::SORTS),
            'range' => 'sometimes|string|in:'.implode(',', GroupPostSearchService::RANGES),
            'photos' => 'sometimes|boolean',
        ]);

        $cursor = (string) $request->input('cursor', '');
        $page = ctype_digit($cursor) ? max(1, min((int) $cursor, GroupPostSearchService::MAX_PAGE)) : 1;

        $results = GroupPostSearchService::search(
            $group,
            (string) $request->input('q'),
            $this->filtered($user),
            (string) $request->input('sort', 'best'),
            (string) $request->input('range', 'any'),
            $request->boolean('photos'),
            $this->limit($request, 20),
            $page
        );

        return response()->json([
            'data' => GroupApiService::posts($results->items(), $user ? (int) $user->profile_id : null),
            'meta' => [
                'next_cursor' => $results->hasMorePages() && $page < GroupPostSearchService::MAX_PAGE ? (string) ($page + 1) : null,
                'total' => $results->total(),
            ],
        ]);
    }

    public function similar(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->joined($id, $user);

        $this->validate($request, [
            'q' => 'required|string|max:'.GroupPostSearchService::MAX_QUERY,
        ]);

        $posts = GroupPostSearchService::similar($group, (string) $request->input('q'), $this->filtered($user));

        return response()->json(GroupApiService::posts($posts, (int) $user->profile_id));
    }

    public function preview(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->interactable($id, $user);

        $this->validate($request, [
            'text' => 'sometimes|nullable|string|max:'.max((int) config_cache('pixelfed.max_caption_length'), GroupCommentsController::MAX_LENGTH),
        ]);

        return response()->json(GroupDraftPreviewService::preview($group, (int) $user->profile_id, (string) $request->input('text', '')));
    }

    public function show(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);

        $post = $this->findPost($group, $postId);
        $res = GroupApiService::posts([$post], $user ? (int) $user->profile_id : null, true)[0] ?? null;

        abort_unless($res, 404, 'Record not found');

        RemoteRepliesPipeline::queueFor($post);

        return response()->json($res);
    }

    public function likes(Request $request, int|string $id, int|string $postId): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->readable($id, $user);
        $post = $this->findPost($group, $postId);

        return $this->likers($request, $group, $user, GroupLike::query()->where('status_id', $post->id)->whereNull('comment_id'));
    }

    public function store(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);
        $pid = (int) $user->profile_id;

        abort_unless(GroupService::canPost($group->id, $pid), 403, 'You cannot post in this group right now.');
        abort_if((bool) (GroupRemoteService::details($group)['posting_restricted'] ?? false), 403, 'Only moderators can post in this group.');

        $this->validate($request, [
            'content' => 'sometimes|nullable|string|max:'.(int) config_cache('pixelfed.max_caption_length'),
            'title' => 'sometimes|nullable|string|max:'.self::TITLE_LENGTH,
            'media' => 'sometimes|array|max:'.self::MAX_MEDIA,
            'media.*' => $this->mediaRule(),
            'alt' => 'sometimes|array|max:'.self::MAX_MEDIA,
            'alt.*' => 'nullable|string|max:'.(int) config_cache('pixelfed.max_altext_length'),
            'camera' => 'sometimes|boolean',
            'klipy' => 'sometimes|nullable',
            'language' => PostLanguageService::INPUT_RULE,
            ...GroupPollService::rules(),
        ]);

        $content = trim((string) $request->input('content', ''));
        $title = $this->title($request->input('title'));
        $files = array_values(array_filter((array) $request->file('media', []), fn ($file) => $file instanceof UploadedFile));
        $gif = KlipyService::requested($request);
        $poll = GroupPollService::fromInput(is_array($request->input('poll')) ? $request->input('poll') : null);
        $alt = (array) $request->input('alt', []);

        abort_if($content === '' && $title === null && ! $files && ! $gif, 422, 'Write something or add a photo or video.');
        abort_if($files && $gif, 422, 'Add photos and videos or a GIF, not both.');
        abort_if($poll && $title === null, 422, 'Add a question for your poll.');
        abort_if($poll && ($files || $gif), 422, "A poll can't have photos, videos or a GIF.");

        $this->checkVideos($files, 0);

        abort_if(
            AltTextPolicy::required($user) && collect($files)->contains(fn (UploadedFile $file, int $index) => ! GroupVideoService::accepts($file) && ! AltTextPolicy::described($alt[$index] ?? null)),
            422,
            AltTextPolicy::MESSAGE
        );

        $post = new GroupPost;
        $post->group_id = $group->id;
        $post->profile_id = $pid;
        $post->title = $title;
        $post->caption = e($content);
        $post->rendered = GroupRichTextService::rendered($group, $content);
        $post->type = $files || $gif ? 'photo' : 'text';
        $post->visibility = 'public';
        $post->language = $content === '' && $title === null ? null : PostLanguageService::forInput($request->input('language'), $user);
        $post->save();

        if ($poll) {
            GroupPollService::create($post, $poll);
        }

        $camera = $request->boolean('camera', true);
        $converting = false;

        foreach ($files as $index => $file) {
            $converting = $this->storeMedia($group, $post, $file, $index, $alt[$index] ?? null, $camera) || $converting;
        }

        if ($gif) {
            KlipyMedia::createForGroup($group, $post, $gif, is_string($alt[0] ?? null) ? $alt[0] : null);
            GroupMediaService::del($post->id);
        }

        NewPostPipeline::dispatchSync($post);
        GroupFeedService::add($group->id, $post->id);
        GroupApiService::touch($group);
        GroupSeenService::mark((int) $group->id, $pid);

        if ($converting) {
            VideoConvertPipeline::dispatch((int) $post->id, true)->onQueue('mmo');
        } else {
            GroupFederationService::postCreated($group, $post);
        }

        GroupNotificationService::posted($group, $post, GroupRichTextService::render($group, $content)['mentions']);
        GroupMentionLookupPipeline::queueFor(GroupMentionLookupPipeline::POST, (int) $post->id, $content);

        GroupService::log(
            $group->id,
            $pid,
            'group:status:created',
            [
                'type' => $post->type,
                'status_id' => $post->id,
            ],
            GroupPost::class,
            $post->id
        );

        $res = GroupApiService::posts([$post], $pid)[0] ?? null;

        abort_unless($res, 500, 'Your post was saved but could not be loaded.');

        return response()->json($res, 201);
    }

    public function update(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);
        $post = $this->findPost($group, $postId);
        $pid = (int) $user->profile_id;

        abort_unless((int) $post->profile_id === $pid, 403, 'You can only edit your own posts.');
        abort_unless(GroupService::canPost($group->id, $pid), 403, 'You cannot post in this group right now.');
        abort_if(GroupEditService::count(GroupEditService::POST, $post->id) >= GroupEditService::LIMIT, 422, "This post can't be edited again.");

        $this->validate($request, [
            'content' => 'sometimes|nullable|string|max:'.(int) config_cache('pixelfed.max_caption_length'),
            'title' => 'sometimes|nullable|string|max:'.self::TITLE_LENGTH,
            'media_order' => 'present|nullable|string|max:400',
            'media' => 'sometimes|array|max:'.self::MAX_MEDIA,
            'media.*' => $this->mediaRule(),
            'alt' => 'sometimes|array|max:'.self::MAX_MEDIA,
            'alt.*' => 'nullable|string|max:'.(int) config_cache('pixelfed.max_altext_length'),
            'camera' => 'sometimes|boolean',
        ]);

        $content = trim((string) $request->input('content', ''));
        $tokens = array_values(array_filter(array_map('trim', explode(',', (string) $request->input('media_order', ''))), fn ($token) => $token !== ''));
        $files = array_values(array_filter((array) $request->file('media', []), fn ($file) => $file instanceof UploadedFile));
        $alt = (array) $request->input('alt', []);
        $existing = GroupMedia::whereStatusId($post->id)->where('is_comment', false)->get()->keyBy(fn (GroupMedia $media) => (string) $media->id);

        abort_if(count($tokens) > self::MAX_MEDIA, 422, 'A post can have up to '.self::MAX_MEDIA.' photos and videos.');
        abort_if(count($tokens) !== count(array_unique($tokens)), 422, 'Each photo or video can only be added once.');

        $added = [];

        foreach ($tokens as $token) {
            if (ctype_digit($token)) {
                abort_unless($existing->has($token), 422, 'That photo or video is no longer part of this post.');
            } else {
                abort_unless(preg_match('/^n(\d+)$/', $token, $match) === 1 && isset($files[(int) $match[1]]), 422, 'A new photo or video is missing.');
                $added[$token] = $files[(int) $match[1]];
            }
        }

        $kept = $existing->filter(fn (GroupMedia $media, string|int $key) => in_array((string) $key, $tokens, true));

        $this->checkVideos(array_values($added), $kept->filter(fn (GroupMedia $media) => GroupVideoService::is($media))->count());

        $title = $request->has('title') ? $this->title($request->input('title')) : $post->title;
        $hasPoll = GroupPollService::forPost($post->id) !== null;

        abort_if($content === '' && $title === null && $tokens === [], 422, 'Write something or add a photo or video.');
        abort_if($hasPoll && $title === null, 422, 'A poll needs a question.');
        abort_if($hasPoll && $tokens !== [], 422, "A poll can't have photos or videos.");

        $before = GroupEditService::snapshot($post);
        $caption = e($content);
        $describe = fn (string $token, ?string $current) => array_key_exists($token, $alt) ? $this->altText($alt[$token]) : $current;
        $planned = array_map(fn (string $token) => [
            'id' => $token,
            'description' => $describe($token, $existing->get($token)?->cw_summary),
        ], $tokens);

        $camera = $request->boolean('camera', true);

        if ($caption === (string) $before['caption'] && $title === $before['title'] && $planned === $before['media']) {
            if ($request->has('camera') && GroupCameraService::hide($kept, ! $camera)) {
                GroupCameraService::forget($post->id);
                GroupFederationService::postUpdated($group, $post);
            }

            return response()->json(GroupApiService::posts([$post], $pid)[0] ?? null);
        }

        $photo = function (string $token) use ($existing, $added): bool {
            $media = $existing->get($token);

            if ($media) {
                return $media->provider === null && ! GroupVideoService::is($media);
            }

            return isset($added[$token]) && ! GroupVideoService::accepts($added[$token]);
        };

        abort_if(
            AltTextPolicy::required($user) && collect($planned)->contains(fn (array $item) => ! AltTextPolicy::described($item['description']) && $photo($item['id'])),
            422,
            AltTextPolicy::MESSAGE
        );

        foreach ($existing as $key => $media) {
            if (! in_array((string) $key, $tokens, true)) {
                GroupContentService::deleteMedia($media);
            }
        }

        $converting = false;

        foreach ($tokens as $index => $token) {
            $media = $existing->get($token);

            if ($media) {
                $media->order = $index + 1;
                $media->cw_summary = $describe($token, $media->cw_summary);
                $media->save();

                continue;
            }

            $converting = $this->storeMedia($group, $post, $added[$token], $index, $describe($token, null), $camera) || $converting;
        }

        if ($request->has('camera')) {
            GroupCameraService::hide($kept, ! $camera);
        }

        $post->caption = $caption;
        $post->rendered = GroupRichTextService::rendered($group, $content);
        $post->title = $title;
        $post->type = $tokens ? 'photo' : 'text';
        $post->edited_at = now();
        $post->save();

        GroupMediaService::del($post->id);
        GroupCameraService::forget($post->id);
        GroupPostHashtag::whereGroupId($group->id)->whereStatusId($post->id)->delete();
        NewPostPipeline::dispatchSync($post);

        if ($converting) {
            VideoConvertPipeline::dispatch((int) $post->id, false)->onQueue('mmo');
        } else {
            GroupFederationService::postUpdated($group, $post);
        }

        GroupApiService::forgetPost($group->id, $post->id);
        GroupMentionLookupPipeline::queueFor(GroupMentionLookupPipeline::POST, (int) $post->id, $content);
        GroupApiService::del($group->id);

        GroupEditService::record(GroupEditService::POST, $post, $before, GroupEditService::snapshot($post));
        GroupService::log($group->id, $pid, 'group:status:edited', ['status_id' => $post->id], GroupPost::class, $post->id);

        $res = GroupApiService::posts([$post->fresh()], $pid)[0] ?? null;

        abort_unless($res, 500, 'Your edit was saved but could not be loaded.');

        return response()->json($res);
    }

    public function history(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);
        $post = $this->findPost($group, $postId);

        return response()->json(GroupEditService::history(GroupEditService::POST, $post->id));
    }

    public function destroy(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->findGroup($id);
        $post = $this->findPost($group, $postId);

        abort_unless(
            (int) $post->profile_id === (int) $user->profile_id || $this->canModerate($group, $user),
            403,
            'You cannot delete this post.'
        );

        GroupContentService::deletePost($group, $post, (int) $user->profile_id);
        GroupFederationService::postDeleted($group, $post, (int) $user->profile_id);

        return response()->json(['id' => (string) $post->id, 'deleted' => true]);
    }

    public function like(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        [$group, $post] = $this->interactive($user, $id, $postId);
        $pid = (int) $user->profile_id;

        $like = GroupLike::firstOrCreate([
            'group_id' => $group->id,
            'profile_id' => $pid,
            'status_id' => $post->id,
        ]);

        if ($like->wasRecentlyCreated) {
            GroupPost::whereKey($post->id)->increment('likes_count');
            GroupsLikeService::add($pid, $post->id);
            GroupApiService::forgetPost($group->id, $post->id);
            GroupNotificationService::postLiked($post, $pid);
            GroupService::log($group->id, $pid, 'group:like', null, GroupLike::class, $like->id);
            GroupFederationService::liked($group, $like);
        }

        return $this->likeState($post, true);
    }

    public function unlike(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        [$group, $post] = $this->interactive($user, $id, $postId);
        $pid = (int) $user->profile_id;

        $likes = GroupLike::whereGroupId($group->id)
            ->whereProfileId($pid)
            ->whereStatusId($post->id)
            ->get();

        $deleted = GroupLike::query()->whereKey($likes->modelKeys())->delete();

        if ($deleted) {
            GroupPost::whereKey($post->id)->where('likes_count', '>', 0)->decrement('likes_count');
            GroupsLikeService::remove($pid, $post->id);
            GroupApiService::forgetPost($group->id, $post->id);
            GroupNotificationService::unliked((int) $post->id, $pid);
            $likes->each(fn (GroupLike $like) => GroupFederationService::unliked($group, $like));
        }

        return $this->likeState($post, false);
    }

    /**
     * @return array{0: User, 1: Group, 2: GroupPost}
     */
    protected function moderating(Request $request, $id, $postId): array
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);

        abort_unless($group->local && $this->canModerate($group, $user), 403, 'Only group moderators can do that.');

        return [$user, $group, $this->findPost($group, $postId)];
    }

    protected function moderationState(GroupPost $post, int $pid): JsonResponse
    {
        $res = GroupApiService::posts([$post->fresh() ?? $post], $pid)[0] ?? null;

        abort_unless($res, 404, 'Record not found');

        return response()->json($res);
    }

    protected function interactive(User $user, $id, $postId): array
    {
        $group = $this->interactable($id, $user);

        abort_unless(GroupService::canLike($group->id, $user->profile_id), 403, 'You cannot like posts in this group right now.');

        return [$group, $this->findPost($group, $postId)];
    }

    protected function likeState(GroupPost $post, bool $liked): JsonResponse
    {
        return response()->json([
            'id' => (string) $post->id,
            'favourited' => $liked,
            'favourites_count' => (int) GroupPost::whereKey($post->id)->value('likes_count'),
        ]);
    }

    protected function title(mixed $value): ?string
    {
        $text = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', strip_tags($value))) : '';

        return $text !== '' ? mb_substr($text, 0, self::TITLE_LENGTH) : null;
    }

    protected function altText(mixed $value): ?string
    {
        $text = is_string($value) ? trim(strip_tags($value)) : '';

        return $text !== '' ? $text : null;
    }

    protected function mediaRule(): string
    {
        $types = implode(',', [...self::PHOTO_TYPES, ...GroupVideoService::types()]);

        return 'required|file|mimetypes:'.$types.'|max:'.(int) config_cache('pixelfed.max_photo_size');
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    protected function checkVideos(array $files, int $kept): void
    {
        $videos = array_filter($files, fn (UploadedFile $file) => GroupVideoService::accepts($file));

        if ($videos === []) {
            return;
        }

        abort_if($kept + count($videos) > GroupVideoService::limit(), 422, GroupVideoService::limitMessage());

        foreach ($videos as $video) {
            abort_unless(GroupVideoService::playable($video), 422, GroupVideoService::UNPLAYABLE);
        }
    }

    protected function storeMedia(Group $group, GroupPost $post, UploadedFile $file, int $index, ?string $alt, bool $camera = true): bool
    {
        $path = $file->storePublicly(GroupMediaService::path($group->id, $post->profile_id, $post->id));

        $media = new GroupMedia;
        $media->group_id = $group->id;
        $media->status_id = $post->id;
        $media->profile_id = $post->profile_id;
        $media->media_path = $path;
        $media->size = $file->getSize();
        $media->mime = $file->getMimeType();
        $media->order = $index + 1;
        $media->cw_summary = $alt !== null && trim($alt) !== '' ? trim(strip_tags($alt)) : null;
        $media->save();

        GroupCameraService::capture($media, ! $camera);
        GroupMediaService::prepare($media);

        if (GroupVideoService::pending($media)) {
            return true;
        }

        ImageS3UploadPipeline::dispatchSync($media);

        return false;
    }
}
