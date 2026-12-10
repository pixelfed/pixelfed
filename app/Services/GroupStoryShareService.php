<?php

namespace App\Services;

use App\Federation\ActivityBuilders\GroupActivityBuilder;
use App\Models\Group;
use App\Models\GroupBlock;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Models\Story;
use App\Models\StoryShare;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPostService;
use Illuminate\Support\Collection;

class GroupStoryShareService
{
    public const KIND = 'group';

    public const ACTION = 'group:story';

    public static function publicGroup(?Group $group): bool
    {
        return $group instanceof Group
            && ! $group->is_private
            && ! $group->local_only
            && $group->status === null
            && ! GroupApiService::signedInOnly($group);
    }

    public static function mediaFits(GroupMedia $media): bool
    {
        $mime = (string) $media->mime;

        return str_starts_with($mime, 'image/') || (str_starts_with($mime, 'video/') && is_string($media->thumbnail_url) && $media->thumbnail_url !== '');
    }

    public static function media(GroupPost $post): ?GroupMedia
    {
        $items = GroupMedia::query()
            ->where('status_id', $post->id)
            ->where('is_comment', false)
            ->orderBy('order')
            ->get();

        foreach ($items as $item) {
            if (self::mediaFits($item)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param  iterable<GroupPost>  $posts
     * @return array<int, bool>
     */
    public static function flags(iterable $posts): array
    {
        $posts = collect($posts)->filter(fn ($post) => $post instanceof GroupPost);

        $candidates = $posts->filter(fn (GroupPost $post) => $post->visibility === 'public' && ! $post->is_nsfw);

        if ($candidates->isEmpty()) {
            return $posts->mapWithKeys(fn (GroupPost $post) => [(int) $post->id => false])->all();
        }

        /** @var Collection<string, Group> $groups */
        $groups = Group::query()
            ->whereIn('id', $candidates->pluck('group_id')->unique()->values()->all())
            ->get()
            ->keyBy(fn (Group $group) => (string) $group->id);

        $open = $candidates->filter(function (GroupPost $post) use ($groups) {
            $group = $groups->get((string) $post->group_id);

            return $group instanceof Group && self::publicGroup($group) && ! $group->is_nsfw;
        });

        $shareable = $open->isEmpty()
            ? []
            : GroupMedia::query()
                ->whereIn('status_id', $open->pluck('id')->all())
                ->where('is_comment', false)
                ->get(['id', 'status_id', 'mime', 'thumbnail_url'])
                ->filter(fn (GroupMedia $media) => self::mediaFits($media))
                ->map(fn (GroupMedia $media) => (int) $media->status_id)
                ->unique()
                ->values()
                ->all();

        return $posts->mapWithKeys(fn (GroupPost $post) => [(int) $post->id => in_array((int) $post->id, $shareable, true)])->all();
    }

    /**
     * @return array{post: GroupPost, group: Group, media: GroupMedia, author: Profile}
     */
    public static function shareable(Profile $sharer, int|string $postId): array
    {
        $post = GroupPost::query()->find($postId);
        $group = $post instanceof GroupPost ? Group::query()->find($post->group_id) : null;

        if (! $post instanceof GroupPost || ! $group instanceof Group || $post->visibility !== 'public' || ! self::publicGroup($group)) {
            abort(404, 'This post is not available.');
        }

        $author = Profile::query()->find($post->profile_id);

        if (! $author instanceof Profile || $author->status !== null) {
            abort(404, 'This post is not available.');
        }

        abort_if((bool) $post->is_nsfw || (bool) $group->is_nsfw, 422, 'Posts marked sensitive cannot be added to a story.');

        $media = self::media($post);

        if (! $media) {
            abort(422, 'Only posts with a photo or video can be added to a story.');
        }

        abort_if(in_array((int) $sharer->id, array_map('intval', UserFilterService::blocks((int) $author->id)), true), 403, 'You cannot add this post to your story.');
        abort_if(
            GroupBlock::query()->where('group_id', $group->id)->where('profile_id', $sharer->id)->where('is_user', true)->exists(),
            403,
            'You cannot add this post to your story.'
        );
        abort_if(
            (int) $author->id !== (int) $sharer->id && $author->domain === null && ! StoryShareService::setting((int) $author->id, StoryShareService::ALLOW),
            403,
            $author->username.' does not let people add their posts to stories.'
        );

        return ['post' => $post, 'group' => $group, 'media' => $media, 'author' => $author];
    }

    /**
     * @return array<string, mixed>
     */
    public static function card(Profile $sharer, int|string $postId): array
    {
        ['post' => $post, 'group' => $group, 'media' => $media, 'author' => $author] = self::shareable($sharer, $postId);
        $account = AccountService::get((int) $author->id, true);
        $base = url('/api/v1.2/stories/share/groups/'.$post->id.'/image');

        return [
            'id' => (string) $post->id,
            'url' => GroupActivityBuilder::postUrl($group, $post->id),
            'username' => $account['username'] ?? $author->username,
            'acct' => $account['acct'] ?? $author->username,
            'image' => $base,
            'avatar' => $base.'?part=avatar',
            'width' => $media->width ? (int) $media->width : null,
            'height' => $media->height ? (int) $media->height : null,
            'group' => [
                'id' => (string) $group->id,
                'name' => (string) $group->name,
            ],
        ];
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public static function image(Profile $sharer, int|string $postId, string $part): ?array
    {
        ['media' => $media, 'author' => $author] = self::shareable($sharer, $postId);

        if ($part === 'avatar') {
            return StoryShareService::avatar($author);
        }

        $video = str_starts_with((string) $media->mime, 'video/');

        if (! $video && ! $media->cdn_url && is_string($media->media_path) && $media->media_path !== '' && ! str_starts_with($media->media_path, 'remote/')) {
            return StoryShareService::read($media->media_path);
        }

        $url = $video ? $media->thumbnail_url : $media->url();

        if (! is_string($url) || $url === '') {
            return null;
        }

        return StoryShareService::fetch(str_starts_with($url, '/') ? url($url) : $url);
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}|null  $box
     * @return array<string, mixed>
     */
    public static function attach(Story $story, GroupPost $post, Group $group, Profile $author, ?array $box): array
    {
        $url = GroupActivityBuilder::postUrl($group, $post->id);
        $data = is_array($story->story) ? $story->story : [];
        $data['post'] = [
            'kind' => self::KIND,
            'id' => (string) $post->id,
            'group_id' => (string) $group->id,
            'url' => $url,
            'uri' => is_string($post->remote_url) && $post->remote_url !== '' ? $post->remote_url : $url,
            'profile_id' => (string) $author->id,
            'box' => $box,
        ];
        $story->story = $data;

        return $data['post'];
    }

    public static function record(Story $story, GroupPost $post, Profile $sharer): StoryShare
    {
        $share = StoryShare::query()->firstOrCreate(['story_id' => (int) $story->id], [
            'status_id' => null,
            'group_post_id' => (int) $post->id,
            'status_profile_id' => (int) $post->profile_id,
            'profile_id' => (int) $sharer->id,
        ]);

        self::notify($share);

        return $share;
    }

    public static function notify(StoryShare $share): void
    {
        $authorId = (int) $share->status_profile_id;
        $sharerId = (int) $share->profile_id;

        if (! $share->group_post_id || $authorId === $sharerId || ! StoryShareService::setting($authorId, StoryShareService::ALLOW)) {
            return;
        }

        GroupNotificationService::notify($authorId, $sharerId, self::ACTION, (int) $share->group_post_id, GroupPost::class);
    }

    /**
     * @return array{id: string, story_profile_id: string, live: bool, thumb: string|null}|null
     */
    public static function latest(int $postId, int $sharerId): ?array
    {
        $share = StoryShare::query()
            ->where('group_post_id', $postId)
            ->where('profile_id', $sharerId)
            ->latest('id')
            ->first();

        if (! $share) {
            return null;
        }

        $live = Story::query()
            ->whereKey($share->story_id)
            ->where('active', true)
            ->where('expires_at', '>', now())
            ->exists();

        $media = GroupMediaService::get($postId);
        $thumb = is_array($media) && is_string($media[0]['preview_url'] ?? null) ? $media[0]['preview_url'] : null;

        return [
            'id' => (string) $share->id,
            'story_profile_id' => (string) $share->profile_id,
            'live' => $live,
            'thumb' => $thumb,
        ];
    }

    /**
     * @param  array<string, mixed>  $post
     * @param  array<string, float>|null  $box
     * @return array<string, mixed>
     */
    public static function carouselPost(array $post, ?array $box): array
    {
        $id = is_string($post['id'] ?? null) || is_int($post['id'] ?? null) ? (string) $post['id'] : null;
        $groupId = is_string($post['group_id'] ?? null) || is_int($post['group_id'] ?? null) ? (string) $post['group_id'] : null;
        $entity = $id && $groupId ? GroupPostService::get($groupId, $id) : null;
        $group = $entity && $groupId ? Group::query()->find($groupId) : null;
        $available = is_array($entity) && ($entity['visibility'] ?? null) === 'public' && self::publicGroup($group);

        return [
            'id' => $available ? (string) $entity['id'] : null,
            'group_id' => $available ? $groupId : null,
            'username' => $available ? ($entity['account']['acct'] ?? null) : null,
            'url' => $post['url'],
            'available' => $available,
            'box' => $box,
        ];
    }

    public static function localPost(string $href): ?GroupPost
    {
        $host = strtolower((string) parse_url($href, PHP_URL_HOST));

        if ($host === '') {
            return null;
        }

        if (! in_array($host, StoryShareService::localHosts(), true)) {
            return GroupPost::query()->where('remote_url', $href)->first();
        }

        if (! preg_match('#^/groups/(\d+)/p/(\d+)/?$#', (string) parse_url($href, PHP_URL_PATH), $match)) {
            return null;
        }

        return GroupPost::query()->where('group_id', $match[1])->whereKey($match[2])->first();
    }

    public static function fromRemote(Story $story, Profile $sharer, GroupPost $post, string $href): void
    {
        $group = Group::query()->find($post->group_id);
        $data = is_array($story->story) ? $story->story : [];
        $data['post'] = [
            'kind' => self::KIND,
            'id' => (string) $post->id,
            'group_id' => (string) $post->group_id,
            'url' => $group ? GroupActivityBuilder::postUrl($group, $post->id) : $href,
            'uri' => $href,
            'box' => null,
        ];
        $story->story = $data;
        $story->saveQuietly();

        if (! self::publicGroup($group) || $post->visibility !== 'public' || $post->is_nsfw) {
            return;
        }

        if (in_array((int) $sharer->id, array_map('intval', UserFilterService::blocks((int) $post->profile_id)), true)) {
            return;
        }

        if (! StoryShareService::remoteAllowed($sharer)) {
            return;
        }

        if (StoryShareService::setting((int) $post->profile_id, StoryShareService::ALLOW)) {
            self::record($story, $post, $sharer);
        }
    }
}
