<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Jobs\MediaPipeline\MediaSyncLicensePipeline;
use App\Models\User;
use App\Services\AccountService;
use App\Util\Media\License;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class MediaController extends BaseSettingsController
{
    public const MAX_SYNCS_PER_DAY = 2;

    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json($this->format($user));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'default_license' => ['sometimes', 'integer', Rule::in(License::keys())],
            'media_descriptions' => 'sometimes|boolean',
            'sync_licenses' => 'sometimes|boolean',
        ]);

        $sync = $request->boolean('sync_licenses');
        $syncKey = $this->syncKey($user);

        abort_if(
            $sync && (int) Cache::get($syncKey, 0) >= self::MAX_SYNCS_PER_DAY,
            429,
            'You can only sync licenses twice per 24 hours. Try again later.'
        );

        $settings = $this->userSettings($user);
        $compose = array_merge(
            AccountService::defaultSettings()['compose_settings'],
            is_array($settings->compose_settings) ? $settings->compose_settings : []
        );
        $changed = false;

        if ($request->has('default_license') && (int) $compose['default_license'] !== (int) $request->input('default_license')) {
            $compose['default_license'] = (int) $request->input('default_license');
            $changed = true;
        }

        if ($request->has('media_descriptions') && (bool) $compose['media_descriptions'] !== $request->boolean('media_descriptions')) {
            $compose['media_descriptions'] = $request->boolean('media_descriptions');
            $changed = true;
        }

        if ($changed) {
            $settings->compose_settings = $compose;
            $settings->save();
            Cache::forget('profile:compose:settings:'.$user->id);
            AccountService::forgetAccountSettings($user->profile_id);
            AccountService::del($user->profile_id);
        }

        if ($sync) {
            Cache::put($syncKey, (int) Cache::get($syncKey, 0) + 1, 86400);
            MediaSyncLicensePipeline::dispatch($user->id, (int) $compose['default_license']);
        }

        return $this->json(array_merge($this->format($user), ['synced' => $sync]));
    }

    protected function format(User $user): array
    {
        $settings = $this->userSettings($user);
        $compose = array_merge(
            AccountService::defaultSettings()['compose_settings'],
            is_array($settings->compose_settings) ? $settings->compose_settings : []
        );

        return [
            'default_license' => (int) $compose['default_license'],
            'media_descriptions' => (bool) $compose['media_descriptions'],
            'licenses' => collect(License::get())
                ->map(fn ($license) => [
                    'id' => $license['id'],
                    'title' => $license['title'],
                    'name' => $license['name'],
                    'description' => $license['description'],
                    'url' => $license['url'],
                ])
                ->values(),
            'syncs_remaining' => max(0, self::MAX_SYNCS_PER_DAY - (int) Cache::get($this->syncKey($user), 0)),
        ];
    }

    protected function syncKey(User $user): string
    {
        return 'pf:settings:mls_recently:'.$user->id;
    }
}
