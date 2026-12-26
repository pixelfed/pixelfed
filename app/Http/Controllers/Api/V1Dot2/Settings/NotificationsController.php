<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Models\User;
use App\Models\UserSetting;
use App\Services\CollectionNotificationService;
use App\Services\Email\EmailPreferenceService;
use App\Services\NotificationAppGatewayService;
use App\Services\StarterKitNotificationService;
use App\Services\StoryShareService;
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

        $rules = [
            CollectionNotificationService::SETTING => 'sometimes|boolean',
            StarterKitNotificationService::SETTING => 'sometimes|boolean',
            StoryShareService::NOTIFY => 'sometimes|boolean',
        ];
        foreach (EmailPreferenceService::LISTS as $list) {
            $rules['email_'.$list] = 'sometimes|boolean';
        }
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

        if ($request->has(StarterKitNotificationService::SETTING)) {
            StarterKitNotificationService::setEnabled(
                UserSetting::query()->firstOrCreate(['user_id' => $user->id]),
                $request->boolean(StarterKitNotificationService::SETTING)
            );
        }

        if ($request->has(StoryShareService::NOTIFY)) {
            StoryShareService::set(
                UserSetting::query()->firstOrCreate(['user_id' => $user->id]),
                StoryShareService::NOTIFY,
                $request->boolean(StoryShareService::NOTIFY)
            );
        }

        foreach (EmailPreferenceService::LISTS as $list) {
            if ($request->has('email_'.$list)) {
                EmailPreferenceService::set((int) $user->id, $list, $request->boolean('email_'.$list));
            }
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
        $res[StarterKitNotificationService::SETTING] = StarterKitNotificationService::enabled((int) $user->profile_id);
        $res[StoryShareService::NOTIFY] = StoryShareService::setting((int) $user->profile_id, StoryShareService::NOTIFY);

        $email = EmailPreferenceService::for((int) $user->id);

        foreach (EmailPreferenceService::LISTS as $list) {
            $res['email_'.$list.'_available'] = EmailPreferenceService::enabled($list);
            $res['email_'.$list] = (bool) $email->{EmailPreferenceService::COLUMNS[$list]};
        }

        return $res;
    }
}
