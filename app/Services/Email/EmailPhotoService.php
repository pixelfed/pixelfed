<?php

namespace App\Services\Email;

use App\Models\Status;
use App\Services\AdminShadowFilterService;
use App\Services\MemberRoleService;
use App\Services\PublicContentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class EmailPhotoService
{
    public const int MORE_THAN_LIKES = 10;

    public const array EXTENSIONS = ['jpg', 'jpeg', 'png'];

    public const int CAPTION_LENGTH = 140;

    /**
     * @return Builder<Status>
     */
    public static function query(): Builder
    {
        $query = Status::query()
            ->whereNull('uri')
            ->whereNull('in_reply_to_id')
            ->whereNull('reblog_of_id')
            ->where('scope', 'public')
            ->where('is_nsfw', false)
            ->where(fn ($q) => $q->whereNull('cw_summary')->orWhere('cw_summary', ''))
            ->whereIn('type', ['photo', 'photo:album'])
            ->where('likes_count', '>', self::MORE_THAN_LIKES);

        MemberRoleService::excludeFrom($query, 'discover', 'statuses.profile_id');

        $hidden = AdminShadowFilterService::getHideFromPublicFeedsList();

        if ($hidden) {
            $query->whereNotIn('profile_id', $hidden);
        }

        return $query;
    }

    /**
     * @return array{url: string, alt: string, link: string, username: string, likes: int, caption: string}|null
     */
    public static function photo(int|string $statusId): ?array
    {
        if (PublicContentService::restricted()) {
            return null;
        }

        $likes = self::query()->whereKey($statusId)->value('likes_count');

        if ($likes === null) {
            return null;
        }

        $status = PublicContentService::status($statusId);

        if (! $status || ($status['visibility'] ?? null) !== 'public' || ($status['sensitive'] ?? true) || filled($status['spoiler_text'] ?? null)) {
            return null;
        }

        $media = $status['media_attachments'][0] ?? null;

        if (! is_array($media) || ($media['type'] ?? null) !== 'image' || ($media['is_nsfw'] ?? false)) {
            return null;
        }

        $url = collect([$media['preview_url'] ?? null, $media['url'] ?? null])->first(fn ($url) => self::usable($url));

        if ($url === null) {
            return null;
        }

        return [
            'url' => $url,
            'alt' => Str::limit((string) ($media['description'] ?? ''), 300),
            'link' => (string) $status['url'],
            'username' => (string) $status['account']['acct'],
            'likes' => (int) $likes,
            'caption' => Str::limit(Str::squish((string) ($status['content_text'] ?? '')), self::CAPTION_LENGTH),
        ];
    }

    protected static function usable(mixed $url): bool
    {
        if (! is_string($url) || ! str_starts_with($url, 'http') || str_contains($url, 'no-preview')) {
            return false;
        }

        return in_array(strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }
}
