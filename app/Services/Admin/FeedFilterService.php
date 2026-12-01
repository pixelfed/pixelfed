<?php

namespace App\Services\Admin;

use App\Models\AdminShadowFilter;
use App\Models\Profile;
use App\Services\AdminShadowFilterService;

class FeedFilterService
{
    public static function isHidden(int $profileId): bool
    {
        return in_array($profileId, array_map('intval', (array) AdminShadowFilterService::getHideFromPublicFeedsList()), true);
    }

    public static function hide(Profile $profile, int $actorProfileId, ?string $note = null): AdminShadowFilter
    {
        $filter = AdminShadowFilter::query()->updateOrCreate([
            'item_id' => $profile->id,
            'item_type' => Profile::class,
        ], [
            'is_local' => $profile->domain === null,
            'note' => $note,
            'hide_from_public_feeds' => true,
            'active' => true,
            'admin_id' => $actorProfileId,
        ]);

        AdminShadowFilterService::refresh();

        return $filter;
    }

    public static function show(Profile $profile): void
    {
        AdminShadowFilter::query()
            ->where('item_id', $profile->id)
            ->whereIn('item_type', [Profile::class, 'App\Profile'])
            ->delete();

        AdminShadowFilterService::refresh();
    }
}
