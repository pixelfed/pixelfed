<?php

namespace App\Federation\Handlers;

use App\Federation\ActivityBuilders\GroupActivityBuilder;
use App\Jobs\CustomEmojiPipeline\ImportRemoteEmoji;
use App\Jobs\GroupsPipeline\GroupPollTallyPipeline;
use App\Jobs\GroupsPipeline\NewPostPipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupLike;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Models\GroupPostHashtag;
use App\Models\Profile;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupEditService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupFeedService;
use App\Services\Groups\GroupImageCopyService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPollService;
use App\Services\Groups\GroupRemoteMediaService;
use App\Services\Groups\GroupRichTextService;
use App\Services\Groups\GroupVideoService;
use App\Services\GroupService;
use App\Services\PostLanguageService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Throwable;

class GroupContentHandler
{
    const OBJECT_TYPES = ['Page', 'Note', 'Article', 'Question'];

    const TITLED_TYPES = ['Page', 'Article', 'Question'];

    const VOTES = ['Like', 'Dislike'];

    const PUBLIC_ADDRESSES = [GroupActivityBuilder::PUBLIC, 'as:Public', 'Public'];

    const POST_LENGTH = 20000;

    const COMMENT_LENGTH = 5000;

    const SPOILER_LENGTH = 140;

    const MAX_IMAGES = 10;

    const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];

    /**
     * @param  array<string, mixed>  $payload
     * @return array{action: string, group: Group, post?: GroupPost|null, comment?: GroupComment|null, like?: GroupLike|null, mention?: bool, vote?: string}|null
     */
    public static function route(array $payload): ?array
    {
        if (! GroupFederationService::enabled()) {
            return null;
        }

        $object = $payload['object'] ?? null;

        return match ((string) ($payload['type'] ?? '')) {
            'Create' => self::routeCreate($payload),
            'Update' => self::routeExisting('update', $object),
            'Delete' => self::routeDelete($object),
            'Like', 'Dislike' => self::routeVote((string) $payload['type'], $object),
            'Undo' => self::routeUndo($object),
            default => null,
        };
    }

    /**
     * @param  array{action: string, group: Group, post?: GroupPost|null, comment?: GroupComment|null, like?: GroupLike|null, mention?: bool, vote?: string}  $route
     * @param  array<string, mixed>  $payload
     */
    public static function handle(array $route, array $payload): bool
    {
        $consumed = ! ($route['mention'] ?? false);
        $actor = self::actor($payload);

        if (! $actor || $route['action'] === 'duplicate') {
            return $consumed;
        }

        $group = $route['group'];
        $post = $route['post'] ?? null;
        $comment = $route['comment'] ?? null;

        if ($route['action'] === 'post') {
            self::createPost($group, $actor, $payload, (bool) ($route['mention'] ?? false));

            return $consumed;
        }

        if (! $post) {
            return $consumed;
        }

        $vote = ($route['vote'] ?? 'Like') === 'Like';

        switch ($route['action']) {
            case 'comment':
                self::createComment($group, $post, $comment, $actor, $payload);
                break;
            case 'poll_vote':
                self::pollVote($group, $post, $actor, $payload);
                break;
            case 'update':
                $comment ? self::updateComment($group, $comment, $actor, $payload) : self::updatePost($group, $post, $actor, $payload);
                break;
            case 'delete':
                $comment ? self::deleteComment($group, $comment, $actor, $payload) : self::deletePost($group, $post, $actor, $payload);
                break;
            case 'like':
                if ($vote) {
                    self::like($group, $post, $comment, $actor, $payload);
                }
                break;
            case 'unlike':
                if ($vote) {
                    self::unlike($group, $post, $comment, $actor, $payload);
                }
                break;
        }

        return $consumed;
    }

    public static function known(mixed $id): bool
    {
        $id = self::id($id);

        if ($id === null || ! GroupFederationService::enabled()) {
            return false;
        }

        return self::find($id) !== null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function routeCreate(array $payload): ?array
    {
        $object = $payload['object'] ?? null;

        if (! is_array($object) || ! in_array($object['type'] ?? null, self::OBJECT_TYPES, true) || self::id($object) === null) {
            return null;
        }

        if ($existing = self::existing((string) self::id($object))) {
            return ['action' => 'duplicate', ...$existing, 'mention' => self::viaMention($existing)];
        }

        $reply = self::id($object['inReplyTo'] ?? null);

        if ($reply !== null) {
            $target = self::find($reply);

            if (! $target) {
                return null;
            }

            if (! $target['comment'] && GroupPollService::looksLikeVote($object) && GroupPollService::forPost($target['post']->id)) {
                return [
                    'action' => 'poll_vote',
                    'group' => $target['group'],
                    'post' => $target['post'],
                    'comment' => null,
                    'mention' => false,
                ];
            }

            return [
                'action' => 'comment',
                'group' => $target['group'],
                'post' => $target['post'],
                'comment' => $target['comment'],
                'mention' => false,
            ];
        }

        if ($group = self::firstGroup(self::addresses($payload, ['audience', 'target', 'to']))) {
            return ['action' => 'post', 'group' => $group, 'mention' => false];
        }

        if ($group = self::firstGroup([...self::addresses($payload, ['cc']), ...self::mentions($object)])) {
            return ['action' => 'post', 'group' => $group, 'mention' => true];
        }

        return null;
    }

    protected static function routeExisting(string $action, mixed $object): ?array
    {
        $id = self::id($object);
        $existing = $id !== null ? self::existing($id) : null;

        return $existing ? ['action' => $action, ...$existing, 'mention' => self::viaMention($existing)] : null;
    }

    protected static function routeDelete(mixed $object): ?array
    {
        $id = self::id($object);
        $target = $id !== null ? self::find($id) : null;

        return $target ? ['action' => 'delete', ...$target, 'mention' => self::viaMention($target)] : null;
    }

    protected static function routeVote(string $type, mixed $object): ?array
    {
        $id = self::id($object);
        $target = $id !== null ? self::find($id) : null;

        return $target ? ['action' => 'like', ...$target, 'vote' => $type] : null;
    }

    protected static function routeUndo(mixed $object): ?array
    {
        if (is_array($object) && in_array($object['type'] ?? null, self::VOTES, true)) {
            $id = self::id($object['object'] ?? null);
            $target = $id !== null ? self::find($id) : null;

            return $target ? ['action' => 'unlike', ...$target, 'vote' => (string) $object['type']] : null;
        }

        if (! is_string($object) || $object === '') {
            return null;
        }

        $like = GroupLike::query()->where('activity_id', $object)->first();

        if (! $like) {
            return null;
        }

        $target = $like->comment_id
            ? self::located(null, GroupComment::query()->find($like->comment_id))
            : self::located(GroupPost::query()->find($like->status_id), null);

        return $target ? ['action' => 'unlike', ...$target, 'like' => $like, 'vote' => 'Like'] : null;
    }

    /**
     * @return array{group: Group, post: GroupPost, comment: GroupComment|null}|null
     */
    public static function find(string $id): ?array
    {
        $prefix = rtrim((string) config('app.url'), '/').'/groups/';

        if (str_starts_with($id, $prefix) && preg_match('~^(\d+)/(p|c)/(\d+)$~', substr($id, strlen($prefix)), $match)) {
            return $match[2] === 'p'
                ? self::located(GroupPost::query()->where('group_id', $match[1])->find($match[3]), null)
                : self::located(null, GroupComment::query()->where('group_id', $match[1])->find($match[3]));
        }

        return self::existing($id);
    }

    /**
     * @return array{group: Group, post: GroupPost, comment: GroupComment|null}|null
     */
    protected static function existing(string $id): ?array
    {
        $post = GroupPost::query()->where('remote_url', $id)->first();

        if ($post) {
            return self::located($post, null);
        }

        return self::located(null, GroupComment::query()->where('remote_url', $id)->first());
    }

    /**
     * @return array{group: Group, post: GroupPost, comment: GroupComment|null}|null
     */
    protected static function located(?GroupPost $post, ?GroupComment $comment): ?array
    {
        if ($comment) {
            $post = GroupPost::query()->where('group_id', $comment->group_id)->find($comment->status_id);
        }

        if (! $post) {
            return null;
        }

        $group = Group::query()->where('local', true)->find($post->group_id);

        return $group ? ['group' => $group, 'post' => $post, 'comment' => $comment] : null;
    }

    /**
     * @param  array{post: GroupPost, comment: GroupComment|null}  $target
     */
    protected static function viaMention(array $target): bool
    {
        if ($target['comment'] !== null) {
            return false;
        }

        return (self::metadata($target['post'])['via'] ?? null) === 'mention';
    }

    protected static function createPost(Group $group, Profile $actor, array $payload, bool $mention): void
    {
        $object = $payload['object'];

        if (
            ! self::authoredBy($object, $actor)
            || ! self::hostedBy(self::id($object), $actor)
            || ! self::addressed($group, $payload, $mention)
            || ! GroupFederationService::allows($group, $actor, 'post')
        ) {
            return;
        }

        if (self::storePost($group, $actor, $object, $mention ? 'mention' : 'audience')) {
            GroupFederationService::relay($group, $payload, $actor);
            GroupFederationService::shareNewPost($group, $object);
        }
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function storePost(Group $group, Profile $author, array $object, string $via = 'audience'): ?GroupPost
    {
        $content = self::content($object, self::POST_LENGTH);

        if ($content['text'] === '' && ! $content['images'] && $content['title'] === null && $content['link'] === null) {
            return null;
        }

        $post = new GroupPost;
        $post->group_id = $group->id;
        $post->profile_id = $author->id;
        $post->remote_url = (string) self::id($object);
        $post->title = $content['title'];
        $post->caption = e($content['text']);
        $post->rendered = $content['html'];
        $post->type = $content['images'] ? 'photo' : 'text';
        $post->visibility = 'public';
        $post->is_nsfw = (int) $content['sensitive'];
        $post->cw_summary = $content['spoiler'];
        $post->language = PostLanguageService::fromObject($object);
        $post->comments_disabled = (int) (($object['commentsEnabled'] ?? true) === false);
        $post->metadata = self::encodeMetadata([
            'via' => $via,
            'url' => $content['url'],
            'link' => $content['link'],
            'replies' => self::repliesUrl($object),
        ]);
        $post->created_at = $content['published'];

        if (($object['stickied'] ?? false) === true && ! $group->local) {
            $post->pinned_at = $content['published'];
        }

        try {
            $post->save();
        } catch (QueryException) {
            return null;
        }

        GroupPollService::syncRemote($post, $object);
        GroupRemoteMediaService::attach($group, $post, $content['images']);
        GroupImageCopyService::queueLink($group, $post);
        ImportRemoteEmoji::dispatchFor($object);
        NewPostPipeline::dispatchSync($post);
        GroupFeedService::add($group->id, $post->id);
        GroupApiService::touch($group);
        GroupNotificationService::posted($group, $post, GroupNotificationService::localProfiles(self::mentions($object)));

        GroupService::log(
            (string) $group->id,
            (string) $author->id,
            'group:status:created',
            ['type' => $post->type, 'status_id' => $post->id],
            GroupPost::class,
            (string) $post->id
        );

        return $post;
    }

    protected static function createComment(Group $group, GroupPost $post, ?GroupComment $parent, Profile $actor, array $payload): void
    {
        $object = $payload['object'];

        if (
            ! self::authoredBy($object, $actor)
            || ! self::hostedBy(self::id($object), $actor)
            || ! self::addressed($group, $payload)
            || $post->comments_disabled
            || ! GroupFederationService::allows($group, $actor, 'comment')
        ) {
            return;
        }

        if (self::storeComment($group, $post, $parent, $actor, $object)) {
            GroupFederationService::relay($group, $payload, $actor, self::outsider($group, (int) $post->profile_id));
        }
    }

    /**
     * A vote on one of this server's group polls, sent as a Note naming
     * the answer, the way Mastodon and PieFed vote.
     *
     * @param  array<string, mixed>  $payload
     */
    protected static function pollVote(Group $group, GroupPost $post, Profile $actor, array $payload): void
    {
        $object = $payload['object'];
        $poll = GroupPollService::forPost($post->id);

        if (! $poll || $poll->remote || ! self::authoredBy($object, $actor) || ! GroupFederationService::allows($group, $actor, 'like')) {
            return;
        }

        if (GroupPollService::recordRemoteVote($poll, (int) $actor->id, $object)) {
            GroupPollTallyPipeline::queueFor($post);
        }
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function storeComment(Group $group, GroupPost $post, ?GroupComment $parent, Profile $author, array $object): ?GroupComment
    {
        if ($parent && $parent->in_reply_to_id) {
            $parent = GroupComment::query()->where('group_id', $group->id)->find($parent->in_reply_to_id) ?? $parent;
        }

        $content = self::content($object, self::COMMENT_LENGTH);
        $images = array_slice(self::photos($content['images']), 0, 1);

        if ($content['text'] === '' && ! $images) {
            return null;
        }

        $comment = new GroupComment;
        $comment->group_id = $group->id;
        $comment->profile_id = $author->id;
        $comment->status_id = $post->id;
        $comment->in_reply_to_id = $parent?->id;
        $comment->remote_url = (string) self::id($object);
        $comment->caption = e($content['text']);
        $comment->rendered = $content['html'];
        $comment->visibility = 'public';
        $comment->type = $images ? 'photo' : 'text';
        $comment->is_nsfw = (int) $content['sensitive'];
        $comment->cw_summary = $content['spoiler'];
        $comment->language = PostLanguageService::fromObject($object);
        $comment->local = 0;
        $comment->metadata = self::encodeMetadata(['url' => $content['url']]);
        $comment->created_at = $content['published'];

        try {
            $comment->save();
        } catch (QueryException) {
            return null;
        }

        ImportRemoteEmoji::dispatchFor($object);

        if ($images) {
            $ids = GroupRemoteMediaService::attach($group, $comment, $images);
            $comment->media_ids = (string) json_encode(array_map('strval', $ids));
            $comment->saveQuietly();
        }

        GroupContentService::recount($group, $post, $parent);

        GroupNotificationService::commented($group, $post, $comment, $parent, GroupNotificationService::localProfiles(self::mentions($object)));

        GroupService::log(
            (string) $group->id,
            (string) $author->id,
            'group:comment:created',
            ['type' => 'group:post:comment', 'status_id' => $comment->id],
            GroupComment::class,
            (string) $comment->id
        );

        return $comment;
    }

    protected static function updatePost(Group $group, GroupPost $post, Profile $actor, array $payload): void
    {
        $object = $payload['object'] ?? null;

        if (! is_array($object) || (int) $post->profile_id !== (int) $actor->id || ! self::authoredBy($object, $actor)) {
            return;
        }

        self::applyPostUpdate($group, $post, $actor, $object);
        GroupFederationService::relay($group, $payload, $actor);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function applyPostUpdate(Group $group, GroupPost $post, Profile $actor, array $object): void
    {
        $content = self::content($object, self::POST_LENGTH);

        if (($object['type'] ?? null) === 'Question') {
            GroupPollService::syncRemote($post, $object);

            if (self::sameContent($post, $content)) {
                GroupApiService::forgetPost($group->id, $post->id);

                return;
            }
        }
        $before = GroupEditService::snapshot($post);
        $metadata = self::metadata($post);
        $previous = is_array($metadata['link'] ?? null) ? ($metadata['link']['image'] ?? null) : null;
        $copied = is_array($metadata['link'] ?? null) ? ($metadata['link']['copy'] ?? null) : null;
        $metadata['url'] = $content['url'];
        $metadata['link'] = $content['link'];

        if ($metadata['link'] !== null && is_string($copied) && $previous === ($metadata['link']['image'] ?? null)) {
            $metadata['link']['copy'] = $copied;
        }

        $post->title = $content['title'];
        $post->caption = e($content['text']);
        $post->rendered = $content['html'];
        $post->is_nsfw = (int) $content['sensitive'];
        $post->cw_summary = $content['spoiler'];
        $post->language = PostLanguageService::fromObject($object) ?? $post->language;
        $post->comments_disabled = (int) (($object['commentsEnabled'] ?? ! $post->comments_disabled) === false);
        $post->metadata = self::encodeMetadata($metadata);

        $media = self::replaceMedia($group, $post, $content['images']);
        $post->type = $media ? 'photo' : 'text';
        $post->edited_at = Carbon::now();
        $post->save();

        if ($previous !== ($content['link']['image'] ?? null)) {
            GroupImageCopyService::dropItems('link', [(int) $post->id]);
            GroupImageCopyService::queueLink($group, $post);
        }

        GroupMediaService::del($post->id);
        GroupPostHashtag::whereGroupId($group->id)->whereStatusId($post->id)->delete();
        NewPostPipeline::dispatchSync($post);
        GroupApiService::forgetPost($group->id, $post->id);
        GroupApiService::del($group->id);

        $after = GroupEditService::snapshot($post);

        if (self::differs($before, $after) && GroupEditService::count(GroupEditService::POST, $post->id) < GroupEditService::LIMIT) {
            GroupEditService::record(GroupEditService::POST, $post, $before, $after);
        }

        GroupService::log((string) $group->id, (string) $actor->id, 'group:status:edited', ['status_id' => $post->id], GroupPost::class, (string) $post->id);
    }

    /**
     * Whether an update leaves the words alone, as when a poll's server only
     * sends new totals.
     *
     * @param  array<string, mixed>  $content
     */
    protected static function sameContent(GroupPost $post, array $content): bool
    {
        return $post->title === $content['title']
            && (string) $post->caption === e($content['text'])
            && (int) $post->is_nsfw === (int) $content['sensitive']
            && $post->cw_summary === $content['spoiler'];
    }

    protected static function updateComment(Group $group, GroupComment $comment, Profile $actor, array $payload): void
    {
        $object = $payload['object'] ?? null;

        if (! is_array($object) || (int) $comment->profile_id !== (int) $actor->id || ! self::authoredBy($object, $actor)) {
            return;
        }

        self::applyCommentUpdate($group, $comment, $actor, $object);
        GroupFederationService::relay($group, $payload, $actor);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function applyCommentUpdate(Group $group, GroupComment $comment, Profile $actor, array $object): void
    {
        $content = self::content($object, self::COMMENT_LENGTH);
        $before = GroupEditService::snapshot($comment);

        $comment->caption = e($content['text']);
        $comment->rendered = $content['html'];
        $comment->is_nsfw = (int) $content['sensitive'];
        $comment->cw_summary = $content['spoiler'];
        $comment->language = PostLanguageService::fromObject($object) ?? $comment->language;
        $comment->metadata = self::encodeMetadata(['url' => $content['url']]);

        $media = self::replaceMedia($group, $comment, array_slice(self::photos($content['images']), 0, 1));
        $comment->type = $media ? 'photo' : 'text';
        $comment->media_ids = $media ? (string) json_encode(array_map('strval', $media)) : null;
        $comment->edited_at = Carbon::now();
        $comment->save();

        GroupMediaService::delComment((int) $comment->id);
        GroupApiService::forgetPost($group->id, $comment->status_id);

        $after = GroupEditService::snapshot($comment);

        if (self::differs($before, $after) && GroupEditService::count(GroupEditService::COMMENT, $comment->id) < GroupEditService::LIMIT) {
            GroupEditService::record(GroupEditService::COMMENT, $comment, $before, $after);
        }

        GroupService::log((string) $group->id, (string) $actor->id, 'group:comment:edited', ['status_id' => $comment->id], GroupComment::class, (string) $comment->id);
    }

    protected static function deletePost(Group $group, GroupPost $post, Profile $actor, array $payload): void
    {
        if ((int) $post->profile_id !== (int) $actor->id && ! GroupFederationService::moderates($group, $actor)) {
            return;
        }

        GroupContentService::deletePost($group, $post, $actor->id);
        GroupFederationService::relay($group, $payload, $actor);
    }

    protected static function deleteComment(Group $group, GroupComment $comment, Profile $actor, array $payload): void
    {
        if ((int) $comment->profile_id !== (int) $actor->id && ! GroupFederationService::moderates($group, $actor)) {
            return;
        }

        $post = GroupPost::query()->find($comment->status_id);

        GroupContentService::deleteComment($group, $comment, $actor->id);
        GroupFederationService::relay($group, $payload, $actor, $post ? self::outsider($group, (int) $post->profile_id) : null);
    }

    protected static function like(Group $group, GroupPost $post, ?GroupComment $comment, Profile $actor, array $payload): void
    {
        if (! GroupFederationService::allows($group, $actor, 'like')) {
            return;
        }

        if (self::storeLike($group, $post, $comment, $actor, is_string($payload['id'] ?? null) ? $payload['id'] : null)) {
            GroupFederationService::relay($group, $payload, $actor, self::outsider($group, (int) ($comment ?? $post)->profile_id));
        }
    }

    public static function storeLike(Group $group, GroupPost $post, ?GroupComment $comment, Profile $actor, ?string $activityId): ?GroupLike
    {
        $like = GroupLike::query()->firstOrCreate(
            [
                'group_id' => $group->id,
                'profile_id' => $actor->id,
                ...($comment ? ['comment_id' => $comment->id] : ['status_id' => $post->id]),
            ],
            [
                'local' => false,
                'activity_id' => $activityId,
            ]
        );

        if (! $like->wasRecentlyCreated) {
            return null;
        }

        if ($comment) {
            GroupComment::query()->whereKey($comment->id)->increment('likes_count');
            self::notify((int) $comment->profile_id, $actor, 'group:comment:like', (int) $comment->id, GroupComment::class);
            GroupService::log((string) $group->id, (string) $actor->id, 'group:comment:like', null, GroupLike::class, (string) $like->id);
        } else {
            GroupPost::query()->whereKey($post->id)->increment('likes_count');
            self::notify((int) $post->profile_id, $actor, 'group:like', (int) $post->id, GroupPost::class);
            GroupNotificationService::busy($post);
            GroupService::log((string) $group->id, (string) $actor->id, 'group:like', null, GroupLike::class, (string) $like->id);
        }

        GroupApiService::forgetPost($group->id, $post->id);

        return $like;
    }

    protected static function unlike(Group $group, GroupPost $post, ?GroupComment $comment, Profile $actor, array $payload): void
    {
        if (self::removeLike($group, $post, $comment, $actor)) {
            GroupFederationService::relay($group, $payload, $actor, self::outsider($group, (int) ($comment ?? $post)->profile_id));
        }
    }

    public static function removeLike(Group $group, GroupPost $post, ?GroupComment $comment, Profile $actor): bool
    {
        $likes = GroupLike::query()
            ->where('group_id', $group->id)
            ->where('profile_id', $actor->id)
            ->when($comment, fn ($query) => $query->where('comment_id', $comment?->id), fn ($query) => $query->where('status_id', $post->id)->whereNull('comment_id'))
            ->get();

        if ($likes->isEmpty() || ! GroupLike::query()->whereKey($likes->modelKeys())->delete()) {
            return false;
        }

        if ($comment) {
            GroupComment::query()->whereKey($comment->id)->where('likes_count', '>', 0)->decrement('likes_count');
            GroupNotificationService::unliked((int) $comment->id, (int) $actor->id, 'group:comment:like');
        } else {
            GroupPost::query()->whereKey($post->id)->where('likes_count', '>', 0)->decrement('likes_count');
            GroupNotificationService::unliked((int) $post->id, (int) $actor->id);
        }

        GroupApiService::forgetPost($group->id, $post->id);

        return true;
    }

    /**
     * @param  list<array{url: string, mime: string|null, name: string|null, width: int|null, height: int|null, blurhash: string|null, poster?: string|null, duration?: float|null, exif?: mixed}>  $images
     * @return list<int>
     */
    protected static function replaceMedia(Group $group, GroupPost|GroupComment $item, array $images): array
    {
        $current = GroupMedia::query()
            ->where('status_id', $item->id)
            ->where('is_comment', $item instanceof GroupComment)
            ->orderBy('order')
            ->get();

        if ($current->pluck('url')->values()->all() === array_column($images, 'url')) {
            foreach ($current->values() as $index => $media) {
                /** @var GroupMedia $media */
                $media->cw_summary = $images[$index]['name'] ?? null;
                $media->save();
            }

            return array_map('intval', $current->modelKeys());
        }

        $current->each(fn (GroupMedia $media) => GroupContentService::deleteMedia($media));

        return GroupRemoteMediaService::attach($group, $item, $images);
    }

    /**
     * @return array{title: string|null, text: string, html: string|null, images: list<array{url: string, mime: string|null, name: string|null, width: int|null, height: int|null, blurhash: string|null, poster?: string|null, duration?: float|null, exif?: mixed}>, link: array{url: string, image: string|null}|null, sensitive: bool, spoiler: string|null, url: string|null, published: Carbon}
     */
    public static function content(array $object, int $length): array
    {
        $html = is_string($object['content'] ?? null) ? $object['content'] : '';
        $text = self::text($html);

        if ($text === '' && is_array($object['source'] ?? null) && is_string($object['source']['content'] ?? null)) {
            $text = trim($object['source']['content']);
        }

        $title = null;

        $titled = in_array($object['type'] ?? null, self::TITLED_TYPES, true) || (($object['type'] ?? null) === 'Note' && ! isset($object['inReplyTo']));

        if ($titled && is_string($object['name'] ?? null)) {
            $title = trim((string) preg_replace('/\s+/u', ' ', strip_tags($object['name'])));
            $title = $title !== '' ? mb_substr($title, 0, GroupActivityBuilder::TITLE_LENGTH) : null;
        }

        $images = [];
        $link = null;
        $attachments = $object['attachment'] ?? [];
        $attachments = is_array($attachments) && array_is_list($attachments) ? $attachments : [$attachments];

        foreach ($attachments as $attachment) {
            if (! is_array($attachment)) {
                continue;
            }

            $type = (string) ($attachment['type'] ?? '');
            $url = self::url($attachment['url'] ?? $attachment['href'] ?? null);
            $mime = is_string($attachment['mediaType'] ?? null) ? strtolower($attachment['mediaType']) : null;

            if ($url === null) {
                continue;
            }

            $video = self::isVideo($type, $mime);

            if ($video || self::isImage($type, $mime, $url)) {
                if (count($images) < self::MAX_IMAGES) {
                    $images[] = [
                        'url' => $url,
                        'mime' => $mime && ($video || str_starts_with($mime, 'image/')) ? $mime : null,
                        'name' => self::alt($attachment['name'] ?? $attachment['summary'] ?? null),
                        'width' => is_numeric($attachment['width'] ?? null) ? (int) $attachment['width'] : null,
                        'height' => is_numeric($attachment['height'] ?? null) ? (int) $attachment['height'] : null,
                        'blurhash' => is_string($attachment['blurhash'] ?? null) ? mb_substr($attachment['blurhash'], 0, 100) : null,
                        'poster' => $video ? self::url($attachment['icon'] ?? $attachment['preview'] ?? null) : null,
                        'duration' => $video ? self::seconds($attachment['duration'] ?? null) : null,
                        'exif' => $video ? null : ($attachment['exifData'] ?? null),
                    ];
                }

                continue;
            }

            if ($type === 'Link' && $link === null) {
                $link = ['url' => $url, 'image' => null];
            }
        }

        foreach (GroupRichTextService::images($html) as $inline) {
            $url = self::url($inline['url']);

            if ($url === null || count($images) >= self::MAX_IMAGES || in_array($url, array_column($images, 'url'), true)) {
                continue;
            }

            $images[] = ['url' => $url, 'mime' => null, 'name' => self::alt($inline['name']), 'width' => null, 'height' => null, 'blurhash' => null];
        }

        $image = $object['image'] ?? null;
        $image = self::url(is_array($image) ? ($image['url'] ?? null) : $image);

        if ($link !== null) {
            $link['image'] = $image;
        } elseif ($image !== null && $images === [] && ! isset($object['inReplyTo'])) {
            $images[] = ['url' => $image, 'mime' => null, 'name' => null, 'width' => null, 'height' => null, 'blurhash' => null];
        }

        $rendered = GroupRichTextService::sanitize($html);

        $spoiler = is_string($object['summary'] ?? null) ? trim(strip_tags($object['summary'])) : '';
        $published = null;

        try {
            $published = is_string($object['published'] ?? null) ? Carbon::parse($object['published']) : null;
        } catch (Throwable) {
            $published = null;
        }

        return [
            'title' => $title,
            'text' => mb_substr($text, 0, $length),
            'html' => $rendered !== null && mb_strlen($rendered) <= $length * 3 ? $rendered : null,
            'images' => $images,
            'link' => $link,
            'sensitive' => (bool) ($object['sensitive'] ?? false) || $spoiler !== '',
            'spoiler' => $spoiler !== '' ? mb_substr($spoiler, 0, self::SPOILER_LENGTH) : null,
            'url' => self::url($object['url'] ?? null),
            'published' => $published && $published->isPast() ? $published : Carbon::now(),
        ];
    }

    public static function text(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $html = (string) preg_replace_callback(
            '~<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>~is',
            function (array $match) {
                $href = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $label = trim(html_entity_decode(strip_tags($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                if ($label === '' || $label === $href || str_starts_with($label, '@') || str_starts_with($label, '#') || ! preg_match('~^https?://~i', $href)) {
                    return $match[3];
                }

                $stem = (string) preg_replace('~[/…]+$~u', '', $label);

                if ($stem !== '' && preg_match('~^(https?://)?(www\.)?'.preg_quote($stem, '~').'~iu', $href)) {
                    return e($href);
                }

                return $match[3].' ('.e($href).')';
            },
            $html
        );

        $html = (string) preg_replace('~<(script|style|template)\b[^>]*>.*?</\1\s*>~is', '', $html);
        $html = (string) preg_replace('~<br\s*/?>~i', "\n", $html);
        $html = (string) preg_replace('~</li>~i', "\n", $html);
        $html = (string) preg_replace('~</(p|div|ul|ol|h[1-6]|blockquote|pre)>~i', "\n\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_map(fn ($line) => rtrim($line), preg_split('/\R/u', $text) ?: []);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $media
     * @return list<array<string, mixed>>
     */
    protected static function photos(array $media): array
    {
        return array_values(array_filter($media, fn (array $item) => ! str_starts_with((string) ($item['mime'] ?? ''), 'video/')));
    }

    protected static function isVideo(string $type, ?string $mime): bool
    {
        return in_array($type, ['Video', 'Document'], true) && in_array($mime, GroupVideoService::REMOTE_TYPES, true);
    }

    protected static function seconds(mixed $value): ?float
    {
        if (is_numeric($value)) {
            return (float) $value > 0 ? round((float) $value, 2) : null;
        }

        if (! is_string($value) || preg_match('/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?$/', $value, $match) !== 1) {
            return null;
        }

        $seconds = (int) ($match[1] ?? 0) * 3600 + (int) ($match[2] ?? 0) * 60 + (float) ($match[3] ?? 0);

        return $seconds > 0 ? round($seconds, 2) : null;
    }

    protected static function isImage(string $type, ?string $mime, string $url): bool
    {
        if ($mime !== null && ! str_starts_with($mime, 'image/')) {
            return false;
        }

        if (in_array($type, ['Image', 'Document'], true)) {
            return $type === 'Image' || $mime !== null;
        }

        if ($type !== 'Link') {
            return false;
        }

        if ($mime !== null) {
            return true;
        }

        $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

        return in_array($extension, self::IMAGE_EXTENSIONS, true);
    }

    protected static function alt(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim(strip_tags($value));

        return $text !== '' ? mb_substr($text, 0, (int) config_cache('pixelfed.max_altext_length')) : null;
    }

    protected static function url(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = array_is_list($value) ? ($value[0] ?? null) : $value;
            $value = is_array($value) ? ($value['href'] ?? $value['url'] ?? null) : $value;
        }

        if (! is_string($value) || ! preg_match('~^https?://~i', $value) || mb_strlen($value) > 2000) {
            return null;
        }

        $valid = Helpers::validateUrl($value, true);

        return is_string($valid) ? $valid : null;
    }

    public static function id(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, string>  $keys
     * @return array<int, mixed>
     */
    protected static function addresses(array $payload, array $keys): array
    {
        $object = is_array($payload['object'] ?? null) ? $payload['object'] : [];
        $found = [];

        foreach ([$payload, $object] as $source) {
            foreach ($keys as $key) {
                $value = $source[$key] ?? null;

                if ($value === null) {
                    continue;
                }

                $values = is_array($value) && array_is_list($value) ? $value : [$value];

                foreach ($values as $item) {
                    $found[] = $item;

                    if (is_array($item) && isset($item['attributedTo'])) {
                        $found[] = $item['attributedTo'];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @return array<int, mixed>
     */
    protected static function mentions(array $object): array
    {
        $tags = $object['tag'] ?? [];
        $tags = is_array($tags) && array_is_list($tags) ? $tags : [$tags];

        return collect($tags)
            ->filter(fn ($tag) => is_array($tag) && ($tag['type'] ?? null) === 'Mention')
            ->map(fn ($tag) => $tag['href'] ?? null)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, mixed>  $candidates
     */
    protected static function firstGroup(array $candidates): ?Group
    {
        foreach ($candidates as $candidate) {
            if ($group = GroupInboxHandler::localGroup($candidate)) {
                return $group;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function addressed(Group $group, array $payload, bool $mention = false): bool
    {
        if (! $group->is_private) {
            return self::isPublic($payload);
        }

        return ! $mention && ! self::isPublic($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function isPublic(array $payload): bool
    {
        foreach (self::addresses($payload, ['to', 'cc']) as $address) {
            if (in_array(self::id($address), self::PUBLIC_ADDRESSES, true)) {
                return true;
            }
        }

        return false;
    }

    protected static function authoredBy(mixed $object, Profile $actor): bool
    {
        if (! is_array($object)) {
            return false;
        }

        $author = $object['attributedTo'] ?? null;

        if (is_array($author) && array_is_list($author)) {
            $author = $author[0] ?? null;
        }

        return self::id($author) === $actor->remote_url;
    }

    protected static function hostedBy(?string $id, Profile $actor): bool
    {
        if ($id === null || ! str_starts_with(strtolower($id), 'https://') || ! is_string($actor->remote_url)) {
            return false;
        }

        $host = parse_url($id, PHP_URL_HOST);

        return is_string($host) && $host !== '' && strtolower($host) === strtolower((string) parse_url($actor->remote_url, PHP_URL_HOST));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function actor(array $payload): ?Profile
    {
        $url = self::id($payload['actor'] ?? null);

        if ($url === null) {
            return null;
        }

        $actor = Helpers::profileFetch($url);

        return $actor && $actor->domain !== null && $actor->status === null ? $actor : null;
    }

    protected static function outsider(Group $group, int $profileId): ?Profile
    {
        $profile = Profile::query()->whereNotNull('domain')->whereNull('status')->find($profileId);

        if (! $profile || GroupService::isMember($group->id, $profile->id)) {
            return null;
        }

        return $profile;
    }

    protected static function notify(int $recipient, Profile $actor, string $type, int $itemId, string $itemType): void
    {
        if (Profile::query()->whereKey($recipient)->whereNull('domain')->exists()) {
            GroupNotificationService::notify($recipient, $actor->id, $type, $itemId, $itemType);
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    protected static function differs(array $before, array $after): bool
    {
        return $before !== $after;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $object
     */
    public static function repliesUrl(array $object): ?string
    {
        $url = self::id($object['replies'] ?? null);
        $id = self::id($object);

        if ($url === null || $id === null || ! str_starts_with(strtolower($url), 'https://')) {
            return null;
        }

        return strtolower((string) parse_url($url, PHP_URL_HOST)) === strtolower((string) parse_url($id, PHP_URL_HOST)) ? $url : null;
    }

    public static function metadata(GroupPost $post): array
    {
        $metadata = is_string($post->metadata) ? json_decode($post->metadata, true) : $post->metadata;

        return is_array($metadata) ? $metadata : [];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    protected static function encodeMetadata(array $metadata): ?string
    {
        $metadata = array_filter($metadata, fn ($value) => $value !== null);

        return $metadata ? (string) json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
    }
}
