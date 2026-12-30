<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccessibilityController extends BaseSettingsController
{
    protected const FIELDS = [
        'reduce_motion' => 'reduce_motion',
        'high_contrast_mode' => 'high_contrast_mode',
        'optimize_screen_reader' => 'optimize_screen_reader',
        'disable_video_autoplay' => 'video_autoplay',
        'autoplay_gifs' => 'autoplay_gifs',
    ];

    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json($this->format($user));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, collect(self::FIELDS)
            ->keys()
            ->mapWithKeys(fn ($field) => [$field => 'sometimes|boolean'])
            ->all());

        $settings = $this->userSettings($user);

        foreach (self::FIELDS as $field => $column) {
            if ($request->has($field)) {
                $settings->{$column} = $request->boolean($field);
            }
        }

        $settings->save();
        AccountService::forgetAccountSettings($user->profile_id);

        return $this->json($this->format($user));
    }

    protected function format(User $user): array
    {
        $settings = $this->userSettings($user);

        return collect(self::FIELDS)
            ->map(fn ($column) => (bool) $settings->{$column})
            ->all();
    }
}
