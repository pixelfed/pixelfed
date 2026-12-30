<?php

namespace App\Services\Federation;

use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Services\FractalService;
use App\Transformer\ActivityPub\Verb\CreateNote;
use App\Transformer\ActivityPub\Verb\CreateQuestion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class OutboxService
{
    public const LIMIT = 20;

    public const TYPES = ['text', 'photo', 'photo:album', 'video', 'video:album', 'photo:video:album', 'poll'];

    private const CACHE_KEY = 'pf:ap:outbox:v1:';

    private const CACHE_TTL = 60;

    public static function enabled(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled') && (bool) config('federation.activitypub.outbox');
    }

    public static function url(Profile $profile): string
    {
        return $profile->permalink('/outbox');
    }

    public static function pageUrl(Profile $profile): string
    {
        return self::url($profile).'?page=true';
    }

    public static function collection(Profile $profile, int $total): array
    {
        $collection = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => self::url($profile),
            'type' => 'OrderedCollection',
            'totalItems' => max(0, $total),
        ];

        if (self::enabled()) {
            $collection['first'] = self::pageUrl($profile);
        }

        return $collection;
    }

    public static function page(Profile $profile, bool $hidden = false): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => self::pageUrl($profile),
            'type' => 'OrderedCollectionPage',
            'partOf' => self::url($profile),
            'orderedItems' => $hidden ? [] : self::items($profile),
        ];
    }

    public static function items(Profile $profile): array
    {
        if (! self::enabled() || $profile->domain !== null || $profile->status !== null || $profile->is_private || $profile->unlisted) {
            return [];
        }

        return Cache::remember(self::CACHE_KEY.$profile->id, self::CACHE_TTL, fn () => self::build($profile));
    }

    public static function forget(int|string|null $profileId): void
    {
        if ($profileId !== null) {
            Cache::forget(self::CACHE_KEY.$profileId);
        }
    }

    private static function build(Profile $profile): array
    {
        $statuses = Status::query()
            ->where('profile_id', $profile->id)
            ->whereNull('uri')
            ->whereNull('in_reply_to_id')
            ->whereNull('reblog_of_id')
            ->where('scope', 'public')
            ->where('local_only', false)
            ->whereIn('type', self::TYPES)
            ->whereNotIn('id', GatedConversation::query()->select('status_id')->where('profile_id', $profile->id))
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();

        $items = [];

        foreach ($statuses as $status) {
            if (StatusFederationGate::waiting($status->id)) {
                continue;
            }

            $status->setRelation('profile', $profile);

            try {
                $items[] = FractalService::item($status, $status->type === 'poll' ? new CreateQuestion : new CreateNote);
            } catch (Throwable $e) {
                Log::info('OutboxService: post left out', ['status_id' => $status->id, 'error' => $e->getMessage()]);
            }
        }

        return $items;
    }
}
