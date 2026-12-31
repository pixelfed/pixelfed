<?php

namespace App\Services;

use App\Models\CustomEmoji;
use App\Models\Group;
use App\Models\Hashtag;
use App\Models\Newsroom;
use App\Models\Place;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Services\Groups\GroupApiService;
use App\Support\PageMeta;
use Illuminate\Support\Str;

class WebUiMeta
{
    public static function siteName(): string
    {
        $name = config_cache('app.name');

        return is_string($name) && $name !== '' ? $name : 'Pixelfed';
    }

    public static function title(?string $page = null): string
    {
        $site = self::siteName();

        return $page === null || $page === '' ? $site : $page.' · '.$site;
    }

    public static function basic(): PageMeta
    {
        return new PageMeta(title: self::title(), siteName: self::siteName());
    }

    public static function home(): PageMeta
    {
        $description = self::text(config_cache('app.short_description'))
            ?: self::text(config_cache('app.description'))
            ?: 'Photo sharing with no ads and no third-party tracking, powered by Pixelfed.';

        $banner = BrandingService::image('link', 'share') ?? config_cache('app.banner_image');

        return new PageMeta(
            title: self::title(),
            siteName: self::siteName(),
            description: $description,
            canonical: url('/'),
            image: is_string($banner) && $banner !== '' ? $banner : url('storage/headers/default.jpg'),
            card: 'summary_large_image',
        );
    }

    public static function page(string $title, string $path, ?string $description = null): PageMeta
    {
        return new PageMeta(
            title: self::title($title),
            siteName: self::siteName(),
            ogTitle: $title,
            description: $description,
            canonical: url($path),
        );
    }

    public static function newsroom(): PageMeta
    {
        return self::page('Newsroom', '/site/newsroom', 'News and updates from '.self::siteName().'.');
    }

    public static function newsroomPost(Newsroom $post): PageMeta
    {
        $data = NewsroomService::presentPublic($post);
        $description = self::text($data['summary']) ?: null;

        return new PageMeta(
            title: self::title($data['title']),
            siteName: self::siteName(),
            ogTitle: $data['title'],
            description: $description,
            canonical: url($data['path']),
            type: 'article',
            image: $data['header_photo_url'],
            card: $data['header_photo_url'] ? 'summary_large_image' : 'summary',
            robots: $post->auth_only ? 'noindex' : null,
            properties: array_filter(['article:published_time' => $data['published_at']]),
        );
    }

    public static function notFound(): PageMeta
    {
        return new PageMeta(
            title: self::title('Page not found'),
            siteName: self::siteName(),
            robots: 'noindex',
        );
    }

    public static function unavailable(): PageMeta
    {
        return new PageMeta(
            title: self::title('Account unavailable'),
            siteName: self::siteName(),
            robots: 'noindex',
        );
    }

    /**
     * @param  array<string, mixed>  $account
     */
    public static function profileTitle(array $account): string
    {
        $handle = '@'.($account['username'] ?? '');
        $name = CustomEmoji::strip(self::text($account['display_name'] ?? null), $account['emojis'] ?? []);

        return $name !== '' ? $name.' ('.$handle.')' : $handle;
    }

    public static function profile(Profile $profile): PageMeta
    {
        $account = AccountService::get($profile->id, true);

        if (! is_array($account)) {
            return self::unavailable();
        }

        $settings = AccountService::getAccountSettings($profile->id);
        $crawlable = (bool) ($settings['crawlable'] ?? true);
        $followers = (int) ($account['followers_count'] ?? 0);
        $indexable = $crawlable && $followers >= 100 && ! ($account['locked'] ?? false) && ! SensitiveProfileService::has($profile->id);
        $title = self::profileTitle($account);
        $acct = $profile->username.'@'.config('pixelfed.domain.app');

        $links = [
            ['rel' => 'alternate', 'type' => 'application/activity+json', 'href' => $profile->permalink()],
        ];

        if ($settings['show_atom'] ?? false) {
            $links[] = [
                'rel' => 'alternate',
                'type' => 'application/atom+xml',
                'href' => $profile->permalink('.atom'),
                'title' => $profile->username.' on '.self::siteName(),
            ];
        }

        $website = $account['website'] ?? null;

        if (is_string($website) && str_starts_with($website, 'http')) {
            $links[] = ['rel' => 'me', 'type' => 'text/html', 'href' => $website];
        }

        foreach (ProfileFieldService::relMeLinks((int) $profile->id) as $link) {
            $links[] = ['rel' => 'me', 'type' => 'text/html', 'href' => $link];
        }

        if (EmbedService::profileById((int) $profile->id)) {
            $links[] = ['rel' => 'alternate', 'type' => 'application/json+oembed', 'href' => EmbedService::oembedUrl(url('/@'.$profile->username)), 'title' => $title];
        }

        return new PageMeta(
            title: self::title($title),
            siteName: self::siteName(),
            ogTitle: $title,
            description: $indexable ? AccountService::getMetaDescription($profile->id) : null,
            canonical: url('/@'.$profile->username),
            type: 'profile',
            image: $indexable ? ($account['avatar'] ?? null) : null,
            robots: $indexable ? null : 'noindex, nofollow',
            properties: ['profile:username' => $acct],
            links: $links,
        );
    }

    /**
     * @param  array<string, mixed>  $status
     */
    public static function postTitle(array $status): string
    {
        $account = is_array($status['account'] ?? null) ? $status['account'] : [];
        $name = CustomEmoji::strip(self::text($account['display_name'] ?? null), $account['emojis'] ?? []) ?: '@'.($account['username'] ?? '');
        $caption = CustomEmoji::strip(self::text($status['content_text'] ?? null), $status['emojis'] ?? []);

        return $caption !== '' ? $name.': "'.Str::limit($caption, 40, '…').'"' : 'Post by '.$name;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    public static function post(array $status): PageMeta
    {
        $account = $status['account'];
        $media = is_array($status['media_attachments'] ?? null) ? $status['media_attachments'] : [];
        $first = $media[0] ?? null;
        $caption = CustomEmoji::strip(self::text($status['content_text'] ?? null), $status['emojis'] ?? []);
        $sensitive = (bool) ($status['sensitive'] ?? false);
        $type = (string) ($status['pf_type'] ?? '');
        $mixed = $type === 'photo:video:album';
        $image = null;
        $card = 'summary';

        if (is_array($first) && ! $sensitive) {
            if (in_array($type, ['photo', 'photo:album'], true) || ($mixed && ($first['type'] ?? null) === 'image')) {
                $image = $first['url'] ?? null;
                $card = 'summary_large_image';
            } else {
                $image = $first['preview_url'] ?? null;
            }
        }

        $count = count($media);
        $description = $caption !== ''
            ? Str::limit($caption, 200, '…')
            : ($count > 0 ? 'Attached: '.$count.' '.Str::plural($mixed ? 'item' : (string) (($first['type'] ?? null) ?: 'item'), $count) : null);

        $settings = AccountService::getAccountSettings($account['id']);
        $indexable = (bool) ($settings['crawlable'] ?? true) && ($status['visibility'] ?? null) === 'public' && ! SensitiveProfileService::has($account['id']);
        $properties = [
            'profile:username' => $account['username'].'@'.config('pixelfed.domain.app'),
        ];

        if (is_string($status['created_at'] ?? null)) {
            $properties['article:published_time'] = $status['created_at'];
        }

        return new PageMeta(
            title: self::title(self::postTitle($status)),
            siteName: self::siteName(),
            ogTitle: self::profileTitle($account),
            description: $sensitive ? 'Sensitive content' : $description,
            canonical: url('/p/'.$account['username'].'/'.$status['id']),
            type: 'article',
            image: is_string($image) ? $image : null,
            imageAlt: is_array($first) && is_string($first['description'] ?? null) ? $first['description'] : null,
            card: $card,
            robots: $indexable ? null : 'noindex',
            properties: $properties,
            links: [
                ['rel' => 'alternate', 'type' => 'application/activity+json', 'href' => (string) $status['url']],
                ...(EmbedService::post($status['id'] ?? null) ? [[
                    'rel' => 'alternate',
                    'type' => 'application/json+oembed',
                    'href' => EmbedService::oembedUrl(url('/p/'.$account['username'].'/'.$status['id'])),
                    'title' => self::postTitle($status),
                ]] : []),
            ],
        );
    }

    public static function tag(Hashtag|string $tag): PageMeta
    {
        $name = $tag instanceof Hashtag ? $tag->name : ltrim($tag, '#');
        $public = PublicContentService::tagsArePublic() && $tag instanceof Hashtag;
        $count = $tag instanceof Hashtag ? (int) HashtagService::count($tag->id) : 0;

        return new PageMeta(
            title: self::title('#'.$name),
            siteName: self::siteName(),
            description: $public ? 'See '.number_format($count).' '.Str::plural('post', $count).' tagged #'.$name.' on '.self::siteName().'.' : null,
            canonical: url('/tags/'.rawurlencode($name)),
            robots: $public ? null : 'noindex',
        );
    }

    public static function group(Group $group): PageMeta
    {
        $data = GroupApiService::group($group->id) ?? [];
        $name = self::text($data['name'] ?? $group->name) ?: 'Group';
        $description = self::text($data['description'] ?? null);
        $open = ! $group->is_private && ! GroupApiService::signedInOnly($group);
        $image = $group->is_nsfw ? null : (($data['header'] ?? null) ?: ($data['avatar'] ?? null));
        $image = is_string($image) && $image !== '' ? $image : null;

        return new PageMeta(
            title: self::title($name),
            siteName: self::siteName(),
            ogTitle: $name,
            description: $description !== '' ? Str::limit($description, 200) : null,
            canonical: url('/groups/'.$group->id),
            image: $image,
            card: $image && ! empty($data['header']) ? 'summary_large_image' : 'summary',
            robots: $open && $group->discoverable ? null : 'noindex',
        );
    }

    /**
     * @param  array<string, mixed>  $collection
     */
    public static function collection(array $collection): PageMeta
    {
        $title = self::text($collection['title'] ?? null) ?: 'Collection';
        $owner = is_array($collection['account'] ?? null) ? $collection['account'] : null;
        $by = $owner ? ' by '.(CustomEmoji::strip(self::text($owner['display_name'] ?? null), $owner['emojis'] ?? []) ?: '@'.($owner['username'] ?? '')) : '';
        $sensitive = (bool) ($collection['sensitive'] ?? false);
        $thumbnail = is_array($collection['thumbnail'] ?? null) ? $collection['thumbnail'] : [];
        $image = ($thumbnail['type'] ?? null) === 'image' ? ($thumbnail['url'] ?? null) : ($thumbnail['preview_url'] ?? null);
        $image = ! $sensitive && is_string($image) && $image !== '' ? $image : null;
        $federates = PostCollectionService::enabled()
            && ($collection['visibility'] ?? null) === 'public'
            && ! empty($collection['published_at'])
            && $owner
            && ! ($owner['locked'] ?? false)
            && ($owner['local'] ?? true);
        $links = $federates
            ? [['rel' => 'alternate', 'type' => 'application/activity+json', 'href' => PostCollectionService::id((string) $collection['id'])]]
            : [];
        $remote = ! empty($collection['remote']);

        return new PageMeta(
            title: self::title($title.$by),
            siteName: self::siteName(),
            ogTitle: $title.$by,
            description: self::text($collection['description'] ?? null) ?: null,
            canonical: ($remote ? CollectionService::httpsUrl($collection['remote_url'] ?? null) : null) ?? url('/c/'.$collection['id']),
            type: 'article',
            image: $image,
            card: $image ? 'summary_large_image' : 'summary',
            robots: $remote || ($owner && ($owner['locked'] ?? false)) ? 'noindex' : null,
            links: $links,
        );
    }

    public static function starterKit(StarterKit $kit): PageMeta
    {
        $owner = $kit->profile;
        $by = $owner ? ' by '.(CustomEmoji::strip(self::text($owner->name), CustomEmoji::forProfile($owner)) ?: ($owner->domain ? '@'.ltrim((string) $owner->username, '@') : '@'.$owner->username)) : '';
        $title = self::text($kit->name) ?: 'Starter kit';
        $federates = StarterKitFederationService::enabled();
        $remote = $kit->isRemote();

        return new PageMeta(
            title: self::title($title.$by),
            siteName: self::siteName(),
            ogTitle: $title.$by,
            description: self::text($kit->description) ?: null,
            canonical: $remote ? ($kit->remote_url ?? (string) $kit->uri) : $kit->url(),
            type: 'article',
            card: 'summary',
            robots: $remote || ! $kit->discoverable ? 'noindex' : null,
            links: $federates ? [['rel' => 'alternate', 'type' => 'application/activity+json', 'href' => $remote ? (string) $kit->uri : StarterKitFederationService::id($kit)]] : [],
        );
    }

    public static function text(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $plain = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $plain));
    }

    public static function place(Place $place): PageMeta
    {
        $name = implode(', ', array_filter([$place->name, $place->country]));

        return new PageMeta(
            title: self::title($name),
            siteName: self::siteName(),
            ogTitle: $name,
            canonical: url('/discover/places/'.$place->id.'/'.$place->slug),
            robots: 'noindex',
        );
    }

    public static function stories(string $path): PageMeta
    {
        return new PageMeta(
            title: self::title('Stories'),
            siteName: self::siteName(),
            canonical: url($path),
            robots: 'noindex',
        );
    }
}
