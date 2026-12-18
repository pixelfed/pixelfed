<?php

namespace App\Services;

use App\Models\Profile;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ActorTypeService
{
    const CHECKED_KEY = 'pf:actor-type:checked:';

    const CHECKED_TTL = 86400;

    public static function ensure(Profile $profile): Profile
    {
        if (
            $profile->domain === null
            || $profile->actor_type !== null
            || $profile->status !== null
            || ! is_string($profile->remote_url)
            || $profile->remote_url === ''
        ) {
            return $profile;
        }

        if (! Cache::add(self::CHECKED_KEY.$profile->id, 1, self::CHECKED_TTL)) {
            return $profile;
        }

        try {
            $fresh = Helpers::profileUpdateOrCreate($profile->remote_url);
        } catch (Throwable) {
            return $profile;
        }

        return $fresh instanceof Profile && (int) $fresh->id === (int) $profile->id ? $fresh : $profile;
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    public static function ensureMany(array $ids, int $limit = 3): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return;
        }

        Profile::query()
            ->whereIn('id', $ids)
            ->whereNotNull('domain')
            ->whereNull('actor_type')
            ->whereNull('status')
            ->limit($limit)
            ->get()
            ->each(fn (Profile $profile) => self::ensure($profile));
    }
}
