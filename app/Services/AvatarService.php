<?php

namespace App\Services;

use App\Jobs\AvatarPipeline\AvatarStorageLargePurge;
use App\Models\Avatar;
use App\Models\Profile;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToCheckDirectoryExistence;
use League\Flysystem\UnableToRetrieveMetadata;

class AvatarService
{
    public const SIZE = 400;

    public const DEFAULT_PATHS = ['public/avatars/default.jpg', 'public/avatars/default.png'];

    public static function reset(Profile $profile): bool
    {
        $avatar = $profile->avatar;

        if (! $avatar) {
            return false;
        }

        $path = (string) $avatar->media_path;
        $isDefault = $path === '' || in_array($path, self::DEFAULT_PATHS, true);

        if ($isDefault && ! $avatar->cdn_url) {
            return false;
        }

        if (! $isDefault && str_starts_with($path, 'public/')) {
            try {
                Storage::delete($path);
            } catch (Exception) {
            }
        }

        if ($avatar->cdn_url && (bool) config_cache('pixelfed.cloud_storage')) {
            try {
                Storage::disk(config('filesystems.cloud'))->deleteDirectory('cache/avatars/'.$avatar->profile_id);
            } catch (Exception) {
            }
        }

        $avatar->media_path = 'public/avatars/default.jpg';
        $avatar->cdn_url = null;
        $avatar->change_count = $avatar->change_count + 1;
        $avatar->last_processed_at = now();
        $avatar->save();

        Cache::forget('avatar:'.$profile->id);

        return true;
    }

    public static function get($profile_id)
    {
        $exists = Cache::get('avatar:'.$profile_id);
        if ($exists) {
            return BrandingService::avatar($exists);
        }

        $profile = Profile::find($profile_id);
        if (! $profile) {
            return BrandingService::avatar(config('app.url').'/storage/avatars/default.jpg');
        }

        return $profile->avatarUrl();
    }

    public static function disk()
    {
        $storage = [
            'cloud' => boolval(config_cache('pixelfed.cloud_storage')),
            'local' => boolval(config_cache('federation.avatars.store_local')),
        ];

        if (! $storage['cloud'] && ! $storage['local']) {
            return false;
        }

        $driver = $storage['cloud'] == false ? 'local' : config('filesystems.cloud');
        $disk = Storage::disk($driver);

        return $disk;
    }

    public static function storage(Avatar $avatar)
    {
        $disk = self::disk();

        if (! $disk) {
            return;
        }

        $storage = [
            'cloud' => boolval(config_cache('pixelfed.cloud_storage')),
            'local' => boolval(config_cache('federation.avatars.store_local')),
        ];

        $base = ($storage['cloud'] == false ? 'public/cache/' : 'cache/').'avatars/';

        return $disk->allFiles($base.$avatar->profile_id);
    }

    public static function cleanup($avatar, $confirm = false)
    {
        if (! $avatar || ! $confirm) {
            return;
        }

        if ($avatar->cdn_url == null) {
            return;
        }

        $storage = [
            'cloud' => boolval(config_cache('pixelfed.cloud_storage')),
            'local' => boolval(config_cache('federation.avatars.store_local')),
        ];

        if (! $storage['cloud'] && ! $storage['local']) {
            return;
        }

        $disk = self::disk();

        if (! $disk) {
            return;
        }

        $base = ($storage['cloud'] == false ? 'public/cache/' : 'cache/').'avatars/';

        try {
            $exists = $disk->directoryExists($base.$avatar->profile_id);
        } catch (
            UnableToRetrieveMetadata|
            UnableToCheckDirectoryExistence|
            Exception
        ) {
            return;
        }

        if (! $exists) {
            return;
        }

        $files = collect($disk->allFiles($base.$avatar->profile_id));

        if (! $files || ! $files->count() || $files->count() === 1) {
            return;
        }

        if ($files->count() > 5) {
            AvatarStorageLargePurge::dispatch($avatar)->onQueue('mmo');

            return;
        }

        $curFile = Str::afterLast($avatar->cdn_url, '/');

        $files = $files->filter(function ($f) use ($curFile) {
            return ! $curFile || ! str_ends_with($f, $curFile);
        })->each(function ($name) use ($disk) {
            $disk->delete($name);
        });

    }
}
