<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Jobs\GroupsPipeline\ImageResizePipeline;
use App\Jobs\GroupsPipeline\ImageS3DeletePipeline;
use App\Jobs\GroupsPipeline\ImageS3UploadPipeline;
use App\Jobs\GroupsPipeline\NewPostPipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupHashtag;
use App\Models\GroupLike;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Models\GroupPostHashtag;
use App\Models\User;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupFeedService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupsLikeService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class GroupPostsController extends GroupsApiController
{
    const MAX_MEDIA = 4;

    public function index(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->readable($id, $user);
        $this->validatePage($request);

        $filtered = $this->filtered($user);

        $page = GroupPost::whereGroupId($group->id)
            ->whereIn('type', GroupApiService::POST_TYPES)
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 10));

        return $this->respond(GroupApiService::posts($page->items(), (int) $user->profile_id), $this->cursor($page));
    }

    public function media(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->readable($id, $user);
        $this->validatePage($request);

        $filtered = $this->filtered($user);

        $page = GroupPost::whereGroupId($group->id)
            ->whereType('photo')
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 24));

        return $this->respond(GroupApiService::posts($page->items(), (int) $user->profile_id), $this->cursor($page));
    }

    public function topic(Request $request, $id, $tag): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->readable($id, $user);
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
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 10));

        return $this->respond(GroupApiService::posts($page->items(), (int) $user->profile_id), $this->cursor($page));
    }

    public function show(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->readable($id, $user);

        $post = $this->findPost($group, $postId);
        $res = GroupApiService::posts([$post], (int) $user->profile_id, true)[0] ?? null;

        abort_unless($res, 404, 'Record not found');

        return response()->json($res);
    }

    public function store(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);
        $pid = (int) $user->profile_id;

        abort_unless(GroupService::canPost($group->id, $pid), 403, 'You cannot post in this group right now.');

        $this->validate($request, [
            'content' => 'sometimes|nullable|string|max:'.(int) config_cache('pixelfed.max_caption_length'),
            'media' => 'sometimes|array|max:'.self::MAX_MEDIA,
            'media.*' => 'required|image|mimes:jpeg,png|max:'.(int) config_cache('pixelfed.max_photo_size'),
            'alt' => 'sometimes|array|max:'.self::MAX_MEDIA,
            'alt.*' => 'nullable|string|max:'.(int) config_cache('pixelfed.max_altext_length'),
        ]);

        $content = trim((string) $request->input('content', ''));
        $files = array_values(array_filter((array) $request->file('media', []), fn ($file) => $file instanceof UploadedFile));

        abort_if($content === '' && ! $files, 422, 'Write something or add a photo.');

        $post = new GroupPost;
        $post->group_id = $group->id;
        $post->profile_id = $pid;
        $post->caption = e($content);
        $post->type = $files ? 'photo' : 'text';
        $post->visibility = 'public';
        $post->save();

        $alt = (array) $request->input('alt', []);

        foreach ($files as $index => $file) {
            $this->storeMedia($group, $post, $file, $index, $alt[$index] ?? null);
        }

        NewPostPipeline::dispatchSync($post);
        GroupFeedService::add($group->id, $post->id);
        GroupApiService::touch($group);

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

        $media = GroupMedia::whereStatusId($post->id)->get();

        foreach ($media as $item) {
            if (Storage::exists($item->media_path)) {
                Storage::delete($item->media_path);
            }
            ImageS3DeletePipeline::dispatch($item)->onQueue('groups');
        }

        GroupMedia::whereStatusId($post->id)->delete();
        GroupMediaService::del($post->id);

        $comments = GroupComment::whereGroupId($group->id)->whereStatusId($post->id)->pluck('id');
        GroupLike::whereGroupId($group->id)->whereIn('comment_id', $comments->all())->delete();
        GroupComment::whereGroupId($group->id)->whereStatusId($post->id)->delete();
        GroupLike::whereGroupId($group->id)->whereStatusId($post->id)->delete();
        GroupPostHashtag::whereGroupId($group->id)->whereStatusId($post->id)->delete();

        GroupService::log(
            $group->id,
            (int) $user->profile_id,
            'group:status:deleted',
            [
                'type' => $post->type,
                'status_id' => $post->id,
                'author_id' => $post->profile_id,
            ],
            GroupPost::class,
            $post->id
        );

        $post->delete();

        GroupApiService::forgetPost($group->id, $post->id);
        GroupFeedService::del($group->id, $post->id);
        GroupApiService::del($group->id);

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
            GroupService::log($group->id, $pid, 'group:like', null, GroupLike::class, $like->id);
        }

        return $this->likeState($post, true);
    }

    public function unlike(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        [$group, $post] = $this->interactive($user, $id, $postId);
        $pid = (int) $user->profile_id;

        $deleted = GroupLike::whereGroupId($group->id)
            ->whereProfileId($pid)
            ->whereStatusId($post->id)
            ->delete();

        if ($deleted) {
            GroupPost::whereKey($post->id)->where('likes_count', '>', 0)->decrement('likes_count');
            GroupsLikeService::remove($pid, $post->id);
            GroupApiService::forgetPost($group->id, $post->id);
        }

        return $this->likeState($post, false);
    }

    protected function interactive(User $user, $id, $postId): array
    {
        $group = $this->joined($id, $user);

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

    protected function storeMedia(Group $group, GroupPost $post, UploadedFile $file, int $index, ?string $alt): void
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

        ImageResizePipeline::dispatchSync($media);

        $local = storage_path('app/'.$media->media_path);
        $size = is_file($local) ? @getimagesize($local) : false;

        if ($size) {
            $media->width = $size[0];
            $media->height = $size[1];
            $media->save();
        }

        ImageS3UploadPipeline::dispatchSync($media);
    }
}
