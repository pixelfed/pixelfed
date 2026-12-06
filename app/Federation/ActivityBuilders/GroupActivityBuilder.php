<?php

namespace App\Federation\ActivityBuilders;

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupLike;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Services\Groups\GroupApiService;
use Illuminate\Support\Str;

class GroupActivityBuilder
{
    const PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    const TITLE_LENGTH = 200;

    const CONTEXT = [
        'https://www.w3.org/ns/activitystreams',
        'https://w3id.org/security/v1',
        [
            'lemmy' => 'https://join-lemmy.org/ns#',
            'pt' => 'https://joinpeertube.org/ns#',
            'toot' => 'http://joinmastodon.org/ns#',
            'sensitive' => 'as:sensitive',
            'manuallyApprovesFollowers' => 'as:manuallyApprovesFollowers',
            'discoverable' => 'toot:discoverable',
            'postingRestrictedToMods' => 'lemmy:postingRestrictedToMods',
            'moderators' => [
                '@type' => '@id',
                '@id' => 'lemmy:moderators',
            ],
            'featured' => [
                '@type' => '@id',
                '@id' => 'toot:featured',
            ],
            'removeData' => 'lemmy:removeData',
            'stickied' => 'lemmy:stickied',
            'commentsEnabled' => 'pt:commentsEnabled',
        ],
    ];

    public static function groupUrl(Group $group, string $suffix = ''): string
    {
        return (string) $group->permalink($suffix);
    }

    public static function localUrl(Group $group, string $suffix = ''): string
    {
        return rtrim((string) config('app.url'), '/').'/groups/'.$group->id.$suffix;
    }

    public static function postUrl(Group $group, int|string $postId): string
    {
        return self::localUrl($group, '/p/'.$postId);
    }

    public static function commentUrl(Group $group, int|string $commentId): string
    {
        return self::localUrl($group, '/c/'.$commentId);
    }

    public static function likeUrl(Group $group, int|string $likeId): string
    {
        return self::localUrl($group, '/likes/'.$likeId);
    }

    public static function featuredUrl(Group $group): string
    {
        return self::groupUrl($group, '/featured');
    }

    public static function moderatorsUrl(Group $group): string
    {
        return self::groupUrl($group, '/moderators');
    }

    public static function followersUrl(Group $group): string
    {
        if ($group->local) {
            return self::groupUrl($group, '/followers');
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];

        return is_string($metadata['followers'] ?? null) ? $metadata['followers'] : (string) $group->remote_url;
    }

    public static function everyone(Group $group): string
    {
        return $group->is_private ? self::followersUrl($group) : self::PUBLIC;
    }

    public static function postObjectId(Group $group, GroupPost $post): string
    {
        return $post->remote_url ?: self::postUrl($group, $post->id);
    }

    public static function commentObjectId(Group $group, GroupComment $comment): string
    {
        return $comment->remote_url ?: self::commentUrl($group, $comment->id);
    }

    public static function page(Group $group, GroupPost $post, Profile $author): array
    {
        $images = self::images(
            GroupMedia::query()->where('status_id', $post->id)->where('is_comment', false)->orderBy('order')->get()
        );
        $url = self::postObjectId($group, $post);
        $text = GroupApiService::plain($post->caption) ?? '';

        $page = [
            'id' => $url,
            'type' => 'Page',
            'attributedTo' => $author->permalink(),
            'to' => [self::groupUrl($group), self::everyone($group)],
            'cc' => [],
            'audience' => self::groupUrl($group),
            'name' => $post->title ?: self::title($text, $images),
            'content' => self::html($group, $text),
            'mediaType' => 'text/html',
            'source' => [
                'content' => $text,
                'mediaType' => 'text/markdown',
            ],
            'attachment' => $images,
            'sensitive' => (bool) $post->is_nsfw,
            'commentsEnabled' => ! $post->comments_disabled,
            'stickied' => $post->pinned_at !== null,
            'published' => $post->created_at?->toAtomString(),
            'url' => $url,
        ];

        if ($images) {
            $page['image'] = $images[0];
        }

        if ($post->cw_summary) {
            $page['summary'] = $post->cw_summary;
        }

        if ($post->edited_at) {
            $page['updated'] = $post->edited_at->toAtomString();
        }

        return $page;
    }

    public static function note(Group $group, GroupComment $comment, Profile $author): array
    {
        $post = GroupPost::query()->where('group_id', $group->id)->find($comment->status_id);
        $parent = $comment->in_reply_to_id
            ? GroupComment::query()->where('group_id', $group->id)->find($comment->in_reply_to_id)
            : null;
        $repliedTo = $parent ?? $post;
        $parentUrl = match (true) {
            $parent !== null => self::commentObjectId($group, $parent),
            $post !== null => self::postObjectId($group, $post),
            default => self::postUrl($group, (int) $comment->status_id),
        };
        $text = GroupApiService::plain($comment->caption) ?? '';
        $url = self::commentUrl($group, $comment->id);
        $cc = [self::groupUrl($group)];
        $tags = [];
        $recipient = $repliedTo && $repliedTo->profile_id !== $author->id
            ? Profile::query()->whereNotNull('domain')->find($repliedTo->profile_id)
            : null;

        if ($recipient) {
            $cc[] = (string) $recipient->permalink();
            $tags[] = [
                'type' => 'Mention',
                'href' => (string) $recipient->permalink(),
                'name' => '@'.ltrim((string) $recipient->username, '@'),
            ];
        }

        $note = [
            'id' => $url,
            'type' => 'Note',
            'attributedTo' => $author->permalink(),
            'to' => [self::everyone($group)],
            'cc' => $cc,
            'audience' => self::groupUrl($group),
            'inReplyTo' => $parentUrl,
            'content' => self::html($group, $text),
            'mediaType' => 'text/html',
            'source' => [
                'content' => $text,
                'mediaType' => 'text/markdown',
            ],
            'attachment' => $comment->type === 'photo'
                ? self::images(GroupMedia::query()->where('status_id', $comment->id)->where('is_comment', true)->orderBy('order')->get())
                : [],
            'sensitive' => (bool) $comment->is_nsfw,
            'published' => $comment->created_at?->toAtomString(),
            'url' => $url,
        ];

        if ($tags) {
            $note['tag'] = $tags;
        }

        if ($comment->cw_summary) {
            $note['summary'] = $comment->cw_summary;
        }

        if ($comment->edited_at) {
            $note['updated'] = $comment->edited_at->toAtomString();
        }

        return $note;
    }

    public static function create(array $object): array
    {
        return self::wrap('Create', $object, $object['id'].'#create');
    }

    public static function update(array $object): array
    {
        return self::wrap('Update', $object, $object['id'].'#update-'.now()->format('U'));
    }

    public static function delete(Group $group, string $objectId, Profile $actor, ?string $reason = null): array
    {
        $activity = [
            '@context' => self::CONTEXT,
            'id' => $reason === null ? $objectId.'#delete' : self::localUrl($group, '/activities/'.Str::uuid()),
            'type' => 'Delete',
            'actor' => $actor->permalink(),
            'to' => [self::everyone($group)],
            'cc' => [self::groupUrl($group)],
            'audience' => self::groupUrl($group),
            'object' => $objectId,
        ];

        if ($reason !== null) {
            $activity['summary'] = $reason;
        }

        return $activity;
    }

    public static function moderation(Group $group, string $type, Profile $actor, string $object, array $extra = []): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::localUrl($group, '/activities/'.Str::uuid()),
            'type' => $type,
            'actor' => $actor->permalink(),
            'to' => [self::everyone($group)],
            'cc' => [self::groupUrl($group)],
            'audience' => self::groupUrl($group),
            'object' => $object,
            ...$extra,
        ];
    }

    public static function lock(Group $group, string $objectId, Profile $actor): array
    {
        return self::moderation($group, 'Lock', $actor, $objectId);
    }

    public static function feature(Group $group, string $objectId, Profile $actor, bool $pinned): array
    {
        return self::moderation($group, $pinned ? 'Add' : 'Remove', $actor, $objectId, ['target' => self::featuredUrl($group)]);
    }

    public static function moderator(Group $group, Profile $member, Profile $actor, bool $added): array
    {
        return self::moderation($group, $added ? 'Add' : 'Remove', $actor, (string) $member->permalink(), ['target' => self::moderatorsUrl($group)]);
    }

    public static function block(Group $group, Profile $target, Profile $actor, bool $removeData, ?string $reason): array
    {
        $extra = ['target' => self::groupUrl($group), 'removeData' => $removeData];

        if ($reason !== null && $reason !== '') {
            $extra['summary'] = $reason;
        }

        return self::moderation($group, 'Block', $actor, (string) $target->permalink(), $extra);
    }

    public static function like(Group $group, GroupLike $like, string $objectId, Profile $actor): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::likeUrl($group, $like->id),
            'type' => 'Like',
            'actor' => $actor->permalink(),
            'to' => [self::everyone($group)],
            'cc' => [self::groupUrl($group)],
            'audience' => self::groupUrl($group),
            'object' => $objectId,
        ];
    }

    public static function undo(Group $group, array $activity, Profile $actor): array
    {
        unset($activity['@context']);

        return [
            '@context' => self::CONTEXT,
            'id' => $activity['id'].'#undo',
            'type' => 'Undo',
            'actor' => $actor->permalink(),
            'to' => [self::everyone($group)],
            'cc' => [self::groupUrl($group)],
            'audience' => self::groupUrl($group),
            'object' => $activity,
        ];
    }

    public static function announce(Group $group, array $activity, ?string $id = null): array
    {
        unset($activity['@context']);

        return [
            '@context' => self::CONTEXT,
            'id' => $id ?? self::groupUrl($group, '/activities/'.Str::uuid()),
            'type' => 'Announce',
            'actor' => self::groupUrl($group),
            'to' => [self::everyone($group)],
            'cc' => [$group->is_private ? self::groupUrl($group) : self::followersUrl($group)],
            'audience' => self::groupUrl($group),
            'object' => $activity,
        ];
    }

    public static function answer(Group $group, string $type, array $follow): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::groupUrl($group, '#'.strtolower($type).'s/'.hash('sha256', (string) ($follow['id'] ?? ''))),
            'type' => $type,
            'actor' => self::groupUrl($group),
            'object' => $follow,
        ];
    }

    public static function updateGroup(Group $group, array $actor): array
    {
        unset($actor['@context']);

        return [
            '@context' => self::CONTEXT,
            'id' => self::groupUrl($group, '#updates/'.now()->format('U')),
            'type' => 'Update',
            'actor' => self::groupUrl($group),
            'to' => [self::PUBLIC],
            'cc' => [self::groupUrl($group, '/followers')],
            'object' => $actor,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $images
     */
    public static function title(string $text, array $images = []): string
    {
        $line = collect(preg_split('/\R/u', $text) ?: [])
            ->map(fn ($part) => trim((string) $part))
            ->first(fn ($part) => $part !== '');

        if (! $line) {
            $line = trim((string) ($images[0]['name'] ?? ''));
        }

        if ($line === '') {
            return count($images) > 1 ? 'Photos' : 'Photo';
        }

        return Str::limit($line, self::TITLE_LENGTH - 1, '…');
    }

    public static function html(Group $group, string $text): string
    {
        if (trim($text) === '') {
            return '';
        }

        $paragraphs = preg_split('/\R{2,}/u', trim($text)) ?: [];

        return collect($paragraphs)
            ->map(function ($paragraph) use ($group) {
                $escaped = e(trim((string) $paragraph));
                $linked = preg_replace_callback(
                    '~(https?://[^\s<]+)|(?<![\w&])#([\p{L}\p{N}_]{1,64})~u',
                    function (array $match) use ($group) {
                        if ($match[1] !== '') {
                            $href = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                            return '<a href="'.e($href).'" rel="nofollow noopener noreferrer" target="_blank">'.$match[1].'</a>';
                        }

                        $tag = $match[2];

                        return '<a href="'.e(self::localUrl($group, '/topics/'.rawurlencode(Str::lower($tag)))).'" class="hashtag" rel="tag">#'.e($tag).'</a>';
                    },
                    $escaped
                );

                return '<p>'.nl2br((string) $linked, false).'</p>';
            })
            ->implode('');
    }

    /**
     * @param  iterable<GroupMedia>  $media
     * @return array<int, array<string, mixed>>
     */
    public static function images(iterable $media): array
    {
        $out = [];

        foreach ($media as $item) {
            $url = (string) $item->url();

            if ($url === '') {
                continue;
            }

            $image = [
                'type' => 'Image',
                'url' => str_starts_with($url, 'http') ? $url : url($url),
                'mediaType' => $item->mime ?: 'image/jpeg',
            ];

            if ($item->cw_summary) {
                $image['name'] = $item->cw_summary;
            }

            if ($item->width && $item->height) {
                $image['width'] = (int) $item->width;
                $image['height'] = (int) $item->height;
            }

            if ($item->blurhash) {
                $image['blurhash'] = $item->blurhash;
            }

            $out[] = $image;
        }

        return $out;
    }

    protected static function wrap(string $type, array $object, string $id): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => $id,
            'type' => $type,
            'actor' => $object['attributedTo'],
            'to' => $object['to'],
            'cc' => $object['cc'],
            'audience' => $object['audience'],
            'object' => $object,
        ];
    }
}
