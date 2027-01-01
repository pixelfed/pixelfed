<?php

namespace App\Federation\ActivityBuilders;

use App\Federation\Handlers\GroupContentHandler;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupLike;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupCameraService;
use App\Services\Groups\GroupDialectService;
use App\Services\Groups\GroupGifService;
use App\Services\Groups\GroupPollService;
use App\Services\Groups\GroupRichTextService;
use App\Services\Groups\GroupVideoService;
use App\Services\Klipy\KlipyMedia;
use App\Services\Media\ExifData;
use App\Services\PostLanguageService;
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
            'sm' => 'http://smithereen.software/ns#',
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
            'wall' => [
                '@type' => '@id',
                '@id' => 'sm:wall',
            ],
            'accessType' => 'sm:accessType',
            'votersCount' => 'toot:votersCount',
            'pixelfed' => 'http://pixelfed.org/ns#',
            'voterVisibility' => 'pixelfed:voterVisibility',
            ...ExifData::NOTE_CONTEXT_TERMS,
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

    public static function wallUrl(Group $group): string
    {
        if ($group->local) {
            return self::groupUrl($group, '/wall');
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];

        return is_string($metadata['wall'] ?? null) ? $metadata['wall'] : (string) $group->remote_url;
    }

    /**
     * @return array{type: string, id: string, attributedTo: string}
     */
    public static function wallTarget(Group $group): array
    {
        return [
            'type' => 'Collection',
            'id' => self::wallUrl($group),
            'attributedTo' => self::groupUrl($group),
        ];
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
        [$html, $tags, $mentioned] = self::body($group, $text);

        $page = [
            'id' => $url,
            'type' => 'Page',
            'attributedTo' => $author->permalink(),
            'to' => [self::groupUrl($group), self::everyone($group)],
            'cc' => $mentioned,
            'audience' => self::groupUrl($group),
            'name' => $post->title ?: self::title($text, $images),
            'content' => $html,
            ...PostLanguageService::contentMap($post->language, $html),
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

        if ($cover = self::cover($images)) {
            $page['image'] = $cover;
        }

        if ($tags) {
            $page['tag'] = $tags;
        }

        if ($post->cw_summary) {
            $page['summary'] = $post->cw_summary;
        }

        if ($post->edited_at) {
            $page['updated'] = $post->edited_at->toAtomString();
        }

        if ($group->local) {
            $page['target'] = self::wallTarget($group);
        }

        $page = self::restyle($group, $page, $post->title);

        if ($poll = GroupPollService::forPost($post->id)) {
            $page = [...$page, ...GroupPollService::questionFields($poll)];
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
        [$html, $tags, $mentioned] = self::body($group, $text);
        $cc = [self::groupUrl($group)];
        $recipient = $repliedTo && $repliedTo->profile_id !== $author->id
            ? Profile::query()->whereNotNull('domain')->find($repliedTo->profile_id)
            : null;

        if ($recipient) {
            $cc[] = (string) $recipient->permalink();

            if (! in_array((string) $recipient->permalink(), array_column($tags, 'href'), true)) {
                $tags[] = [
                    'type' => 'Mention',
                    'href' => (string) $recipient->permalink(),
                    'name' => '@'.ltrim((string) $recipient->username, '@'),
                ];
            }
        }

        foreach ($mentioned as $href) {
            if (! in_array($href, $cc, true)) {
                $cc[] = $href;
            }
        }

        $starter = $post && $parent && GroupDialectService::style($group) === GroupDialectService::WALL && (int) $post->profile_id !== (int) $author->id
            ? Profile::query()->whereNotNull('domain')->find($post->profile_id)
            : null;

        if ($starter && ! in_array((string) $starter->permalink(), $cc, true)) {
            $cc[] = (string) $starter->permalink();
        }

        $note = [
            'id' => $url,
            'type' => 'Note',
            'attributedTo' => $author->permalink(),
            'to' => [self::everyone($group)],
            'cc' => $cc,
            'audience' => self::groupUrl($group),
            'inReplyTo' => $parentUrl,
            'content' => $html,
            ...PostLanguageService::contentMap($comment->language, $html),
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

        return GroupDialectService::style($group) === GroupDialectService::BOOST ? self::mentionGroup($group, $note) : $note;
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    protected static function restyle(Group $group, array $page, ?string $title): array
    {
        $style = GroupDialectService::style($group);

        if ($style === GroupDialectService::THREAD) {
            return $page;
        }

        $page['type'] = 'Note';
        unset($page['name'], $page['commentsEnabled'], $page['stickied']);

        if ($title !== null && trim($title) !== '') {
            $page['content'] = '<p><strong>'.e($title).'</strong></p>'.$page['content'];
            $page['source']['content'] = $title."\n\n".$page['source']['content'];
        }

        if ($style === GroupDialectService::WALL) {
            $page['to'] = [];
            $page['cc'] = [self::everyone($group), self::groupUrl($group)];
            $page['target'] = self::wallTarget($group);

            return $page;
        }

        $page['to'] = [self::everyone($group)];
        $page['cc'] = [self::groupUrl($group)];

        return self::mentionGroup($group, $page);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    protected static function mentionGroup(Group $group, array $object): array
    {
        $href = self::groupUrl($group);
        $name = '@'.ltrim((string) $group->acct, '@');
        $tags = is_array($object['tag'] ?? null) ? $object['tag'] : [];

        if (! in_array($href, (array) ($object['cc'] ?? []), true)) {
            $object['cc'][] = $href;
        }

        $tags[] = ['type' => 'Mention', 'href' => $href, 'name' => $name];
        $object['tag'] = $tags;
        $object['content'] = (string) ($object['content'] ?? '')
            .'<p><span class="h-card"><a href="'.e($href).'" class="u-url mention">@<span>'.e(explode('@', ltrim($name, '@'))[0]).'</span></a></span></p>';

        return $object;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function boost(Group $group, array $object): array
    {
        unset($object['@context']);

        return [
            '@context' => self::CONTEXT,
            'id' => self::groupUrl($group, '/activities/'.Str::uuid()),
            'type' => 'Announce',
            'actor' => self::groupUrl($group),
            'to' => [self::PUBLIC],
            'cc' => [self::followersUrl($group)],
            'object' => $object,
        ];
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>|null
     */
    public static function wallAdd(Group $group, array $object): ?array
    {
        unset($object['@context']);
        $id = GroupContentHandler::id($object);

        if ($id === null) {
            return null;
        }

        if (self::sameHost($id, self::groupUrl($group))) {
            $object['target'] = self::wallTarget($group);
        } elseif (GroupContentHandler::id($object['target'] ?? null) === self::wallUrl($group)) {
            $object = $id;
        } else {
            return null;
        }

        return [
            '@context' => self::CONTEXT,
            'id' => self::groupUrl($group, '/activities/'.Str::uuid()),
            'type' => 'Add',
            'actor' => self::groupUrl($group),
            'to' => [self::everyone($group)],
            'cc' => [self::followersUrl($group)],
            'object' => $object,
            'target' => self::wallUrl($group),
        ];
    }

    protected static function sameHost(string $a, string $b): bool
    {
        $host = strtolower((string) parse_url($a, PHP_URL_HOST));

        return $host !== '' && $host === strtolower((string) parse_url($b, PHP_URL_HOST));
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

    public static function flag(Group $group, string $objectId, Profile $reporter, string $summary): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::localUrl($group, '/activities/'.Str::uuid()),
            'type' => 'Flag',
            'actor' => $reporter->permalink(),
            'to' => [self::groupUrl($group)],
            'audience' => self::groupUrl($group),
            'object' => $objectId,
            'summary' => $summary,
            'content' => $summary,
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
            $videos = count(array_filter($images, fn ($image) => self::isVideo($image)));

            if ($videos > 0 && $videos === count($images)) {
                return $videos > 1 ? 'Videos' : 'Video';
            }

            return count($images) > 1 ? ($videos > 0 ? 'Photos and videos' : 'Photos') : 'Photo';
        }

        return Str::limit($line, self::TITLE_LENGTH - 1, '…');
    }

    /**
     * @return array{0: string, 1: array<int, array{type: string, href: string, name: string}>, 2: array<int, string>}
     */
    protected static function body(Group $group, string $text): array
    {
        $render = GroupRichTextService::render($group, $text, true);
        $tags = [];
        $cc = [];

        foreach ($render['mentions'] as $profile) {
            $href = (string) $profile->permalink();
            $acct = $profile->domain ? ltrim((string) $profile->username, '@') : $profile->username.'@'.config('pixelfed.domain.app');
            $tags[] = ['type' => 'Mention', 'href' => $href, 'name' => '@'.$acct];

            if ($profile->domain && ! $group->is_private) {
                $cc[] = $href;
            }
        }

        foreach ($render['tags'] as $tag) {
            $tags[] = ['type' => 'Hashtag', 'href' => self::localUrl($group, '/topics/'.rawurlencode($tag)), 'name' => '#'.$tag];
        }

        return [$render['html'], $tags, $cc];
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
            $gif = GroupGifService::details($item);
            $klipy = KlipyMedia::is($item) ? KlipyMedia::image($item) : null;
            $url = $klipy !== null ? $klipy['url'] : ($gif !== null ? (string) $gif['shared_url'] : (string) $item->url());

            if ($url === '') {
                continue;
            }

            $video = GroupVideoService::is($item);

            $image = [
                'type' => $video ? 'Document' : 'Image',
                'url' => str_starts_with($url, 'http') ? $url : url($url),
                'mediaType' => $klipy !== null ? $klipy['mime'] : ($gif !== null ? $gif['shared_mime'] : ($item->mime ?: 'image/jpeg')),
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

            if ($video) {
                $image = [...$image, ...self::videoFields($item)];
            } elseif ($exif = GroupCameraService::exifData($item)) {
                $image['exifData'] = $exif;
            }

            $out[] = $image;
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $attachments
     * @return array<string, mixed>|null
     */
    public static function cover(array $attachments): ?array
    {
        foreach ($attachments as $attachment) {
            if (! self::isVideo($attachment)) {
                return $attachment;
            }

            if (is_array($attachment['icon'] ?? null)) {
                return $attachment['icon'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $attachment
     */
    protected static function isVideo(array $attachment): bool
    {
        return str_starts_with((string) ($attachment['mediaType'] ?? ''), 'video/');
    }

    /**
     * @return array<string, mixed>
     */
    protected static function videoFields(GroupMedia $media): array
    {
        $fields = [];
        $poster = (string) $media->thumbnail_url;

        if ($poster !== '') {
            $extension = strtolower(pathinfo((string) parse_url($poster, PHP_URL_PATH), PATHINFO_EXTENSION));

            $fields['icon'] = [
                'type' => 'Image',
                'mediaType' => match ($extension) {
                    'webp' => 'image/webp',
                    'png' => 'image/png',
                    default => 'image/jpeg',
                },
                'url' => str_starts_with($poster, 'http') ? $poster : url($poster),
            ];
        }

        if ($duration = GroupVideoService::duration($media)) {
            $fields['duration'] = 'PT'.max(1, (int) round($duration)).'S';
        }

        return $fields;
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
