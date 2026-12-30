<?php

namespace App\Observers;

use App\Models\Profile;
use App\Services\AccountService;
use App\Services\CollectionService;
use App\Services\EmbedService;
use App\Services\ProfileFieldService;

class ProfileObserver
{
    /**
     * Handle events after all transactions are committed.
     *
     * @var bool
     */
    public $afterCommit = true;

    /**
     * Handle the Profile "created" event.
     *
     * @return void
     */
    public function created(Profile $profile)
    {
        //
    }

    /**
     * Handle the Profile "updated" event.
     *
     * @return void
     */
    public function updated(Profile $profile)
    {
        AccountService::del($profile->id);

        if ($profile->wasChanged('can_collect')) {
            CollectionService::forgetCollectPolicy((int) $profile->id);
        }

        if ($profile->wasChanged('website')) {
            ProfileFieldService::syncWebsite($profile);
        }

        if ($profile->wasChanged(['unlisted', 'cw'])) {
            EmbedService::forgetModeration((int) $profile->id);
        }
    }

    /**
     * Handle the Profile "deleted" event.
     *
     * @return void
     */
    public function deleted(Profile $profile)
    {
        AccountService::del($profile->id);
    }

    /**
     * Handle the Profile "restored" event.
     *
     * @return void
     */
    public function restored(Profile $profile)
    {
        //
    }

    /**
     * Handle the Profile "force deleted" event.
     *
     * @return void
     */
    public function forceDeleted(Profile $profile)
    {
        //
    }
}
