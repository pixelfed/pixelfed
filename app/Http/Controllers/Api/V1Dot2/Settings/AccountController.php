<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Jobs\DeletePipeline\DeleteAccountPipeline;
use App\Models\Collection;
use App\Models\Media;
use App\Models\OauthClient;
use App\Models\Profile;
use App\Models\User;
use App\Services\AccountService;
use App\Services\PostLanguageService;
use App\Services\ProfileDisplayService;
use App\Services\PronounService;
use App\Util\Localization\Localization;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends BaseSettingsController
{
    public const MAX_PRONOUNS = 4;

    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json($this->format($user));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        if (is_string($request->input('language'))) {
            $request->merge(['language' => Localization::normalizeLocale($request->input('language'))]);
        }

        $this->validate($request, [
            'pronouns' => 'sometimes|array|max:'.self::MAX_PRONOUNS,
            'pronouns.*' => ['string', Rule::in(PronounService::pronouns())],
            'language' => ['sometimes', 'string', Rule::in(Localization::languages())],
            'post_language' => 'sometimes|nullable|string|max:35',
            'profile_layout' => ['sometimes', 'string', Rule::in(Profile::LAYOUTS)],
            'profile_display' => 'sometimes|array',
            'profile_display.posts' => ['sometimes', 'string', Rule::in(ProfileDisplayService::POSTS)],
            'profile_display.columns' => ['sometimes', 'integer', Rule::in(ProfileDisplayService::COLUMNS)],
            'profile_display.spacing' => ['sometimes', 'string', Rule::in(ProfileDisplayService::SPACING)],
            'profile_display.corners' => ['sometimes', 'string', Rule::in(ProfileDisplayService::CORNERS)],
            'profile_display.start' => ['sometimes', 'string', Rule::in(ProfileDisplayService::START)],
            'profile_display.shares' => 'sometimes|boolean',
            'profile_display.switch' => 'sometimes|boolean',
            'profile_display.large_pin' => 'sometimes|boolean',
            'profile_display.collection_style' => ['sometimes', 'string', Rule::in(ProfileDisplayService::COLLECTION_STYLES)],
            'profile_display.kit_style' => ['sometimes', 'string', Rule::in(ProfileDisplayService::KIT_STYLES)],
            'profile_display.pinned_collections' => 'sometimes|array|max:'.ProfileDisplayService::MAX_PINNED_COLLECTIONS,
            'profile_display.pinned_collections.*' => 'required|numeric|distinct',
        ]);

        $pid = (int) $user->profile_id;

        if ($request->has('pronouns')) {
            $pronouns = array_values(array_unique((array) $request->input('pronouns', [])));

            if (count($pronouns)) {
                PronounService::put($pid, $pronouns);
            } else {
                PronounService::clear($pid);
            }
        }

        if ($request->filled('profile_layout') && $user->profile) {
            $user->profile->profile_layout = (string) $request->input('profile_layout');
            $user->profile->save();
        }

        if ($request->has('profile_display')) {
            $changes = array_intersect_key((array) $request->input('profile_display', []), ProfileDisplayService::DEFAULTS);

            foreach (['shares', 'switch', 'large_pin'] as $key) {
                if (array_key_exists($key, $changes)) {
                    $changes[$key] = filter_var($changes[$key], FILTER_VALIDATE_BOOLEAN);
                }
            }

            if (array_key_exists('pinned_collections', $changes)) {
                $ids = ProfileDisplayService::collectionIds($changes['pinned_collections']);
                $current = ProfileDisplayService::fromOther($this->userSettings($user)->other)['pinned_collections'];
                $valid = Collection::query()
                    ->where('profile_id', $pid)
                    ->whereIn('id', $ids)
                    ->where('visibility', 'public')
                    ->whereNotNull('published_at')
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                if (array_diff($ids, $valid, $current) !== []) {
                    throw ValidationException::withMessages(['profile_display.pinned_collections' => 'You can only pin your own public collections.']);
                }

                $changes['pinned_collections'] = array_values(array_intersect($ids, $valid));
            }

            ProfileDisplayService::save($this->userSettings($user), $pid, $changes);
        }

        if ($request->has('post_language')) {
            $code = PostLanguageService::normalize($request->input('post_language'));

            if ($code === null && $request->filled('post_language')) {
                throw ValidationException::withMessages(['post_language' => 'Pick a language from the list.']);
            }

            $settings = $this->userSettings($user);
            $compose = is_array($settings->compose_settings) ? $settings->compose_settings : [];

            if ($code === null) {
                unset($compose[PostLanguageService::SETTING]);
            } else {
                $compose[PostLanguageService::SETTING] = $code;
            }

            $settings->compose_settings = $compose;
            $settings->save();
            Cache::forget('profile:compose:settings:'.$user->id);
        }

        if ($request->filled('language') && $user->language !== $request->input('language')) {
            $user->language = $request->input('language');
            $user->save();

            if ($request->hasSession()) {
                $request->session()->put('locale', $user->language);
            }

            Cache::forget('user:account:id:'.$user->id);
            AccountService::del($pid);
        }

        return $this->json($this->format($user->fresh()));
    }

    public function deactivate(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_if(! config('pixelfed.account_deletion'), 403, 'Account deactivation is not available on this server.');
        abort_if($user->is_admin, 403, 'Admin accounts cannot be deactivated.');

        $this->confirmPassword($request, $user);

        $profile = $user->profile;
        $user->status = 'disabled';
        $profile->status = 'disabled';
        $user->save();
        $profile->save();

        $this->revokeTokens($user);
        Cache::forget('profiles:private');
        AccountService::del($profile->id);
        $this->endSession($request);

        return $this->json(['status' => 'disabled']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_if(! config('pixelfed.account_deletion'), 403, 'Account deletion is not available on this server.');
        abort_if($user->is_admin, 403, 'Admin accounts cannot be deleted.');

        $this->validate($request, [
            'confirm' => 'required|accepted',
        ]);
        $this->confirmPassword($request, $user);

        $profile = $user->profile;
        abort_if($profile->status != null, 400);

        $ts = now()->addMonth();
        $user->email = (string) $user->id;
        $user->password = '';
        $user->status = 'delete';
        $profile->status = 'delete';
        $user->delete_after = $ts;
        $profile->delete_after = $ts;
        $user->save();
        $profile->save();

        Cache::forget('profiles:private');
        AccountService::del($profile->id);
        $this->revokeTokens($user);
        OauthClient::where('user_id', $user->id)->delete();
        $this->endSession($request);
        DeleteAccountPipeline::dispatch($user)->onQueue('low');

        return $this->json(['status' => 'delete', 'delete_after' => $ts->toIso8601String()]);
    }

    protected function format(User $user): array
    {
        $pid = (int) $user->profile_id;
        $activityPub = (bool) config_cache('federation.activitypub.enabled');
        $avatarPath = $user->profile?->avatar?->media_path;

        return [
            'username' => $user->username,
            'pronouns' => array_values((array) PronounService::get($pid)),
            'pronoun_options' => PronounService::pronouns(),
            'pronoun_limit' => self::MAX_PRONOUNS,
            'language' => Localization::normalizeLocale($user->language),
            'post_language' => PostLanguageService::preferred($user),
            'profile_layout' => Profile::headerLayout($user->profile?->profile_layout, true),
            'profile_layouts' => Profile::LAYOUTS,
            'profile_display' => ProfileDisplayService::fromOther($this->userSettings($user)->other),
            'languages' => collect(Localization::locales())
                ->map(fn ($locale) => [
                    'code' => $locale['code'],
                    'name' => $locale['name'],
                    'native_name' => $locale['nativeName'] ?? $locale['name'],
                ])
                ->values(),
            'has_custom_avatar' => $avatarPath && ! in_array($avatarPath, ['public/avatars/default.png', 'public/avatars/default.jpg'], true),
            'storage' => $this->storage($pid),
            'aliases_enabled' => $activityPub,
            'migration_enabled' => $activityPub && (bool) config_cache('federation.migration'),
            'can_delete' => (bool) config('pixelfed.account_deletion') && ! $user->is_admin,
            'parental_controls' => $this->parentalControlsAvailable($user),
            'developers' => (bool) config_cache('pixelfed.oauth_enabled'),
            'personal_tokens' => (bool) config('instance.oauth.pat_enabled'),
        ];
    }

    protected function parentalControlsAvailable(User $user): bool
    {
        if (! config('instance.parental_controls.enabled') || (int) $user->has_roles !== 0) {
            return false;
        }

        return (bool) config_cache('pixelfed.open_registration') ||
            ! config('instance.parental_controls.limits.respect_open_registration');
    }

    protected function storage(int $pid): ?array
    {
        if (! config_cache('pixelfed.enforce_account_limit')) {
            return null;
        }

        $limit = (int) config_cache('pixelfed.max_account_size') * 1024;
        $used = (int) Media::whereProfileId($pid)->sum('size');

        return [
            'used' => $used,
            'limit' => $limit,
            'percent' => $limit > 0 ? min(100, (int) ceil($used / $limit * 100)) : 0,
        ];
    }

    protected function revokeTokens(User $user): void
    {
        $ids = DB::table('oauth_access_tokens')
            ->where('user_id', $user->id)
            ->pluck('id')
            ->all();

        DB::table('oauth_refresh_tokens')
            ->whereIn('access_token_id', $ids)
            ->delete();

        DB::table('oauth_access_tokens')->where('user_id', $user->id)->delete();
    }

    protected function endSession(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $guard = Auth::guard('web');

        if ($guard instanceof SessionGuard) {
            $guard->logout();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
