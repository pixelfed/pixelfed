<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Models\User;
use App\Models\UserSetting;
use App\Services\CollectionNotificationService;
use App\Services\NotificationAppGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationsController extends BaseSettingsController
{
    public const TYPES = ['like', 'follow', 'mention', 'comment'];

    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json($this->format($user));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $rules = [CollectionNotificationService::SETTING => 'sometimes|boolean'];
        foreach (self::TYPES as $type) {
            $rules['notify_'.$type] = 'sometimes|boolean';
        }
        $this->validate($request, $rules);

        if ($request->has(CollectionNotificationService::SETTING)) {
            CollectionNotificationService::setEnabled(
                UserSetting::query()->firstOrCreate(['user_id' => $user->id]),
                $request->boolean(CollectionNotificationService::SETTING)
            );
        }

        foreach (self::TYPES as $type) {
            $field = 'notify_'.$type;
            if ($request->has($field)) {
                $user->{$field} = $request->boolean($field);
            }
        }

        $user->save();

        return $this->json($this->format($user));
    }

    protected function format(User $user): array
    {
        $res = [
            'push_available' => (bool) NotificationAppGatewayService::enabled(),
            'push_active' => (bool) $user->notify_enabled && ! empty($user->expo_token),
        ];

        foreach (self::TYPES as $type) {
            $res['notify_'.$type] = (bool) $user->{'notify_'.$type};
        }

        $res[CollectionNotificationService::SETTING] = CollectionNotificationService::enabled((int) $user->profile_id);

        return $res;
    }
}
