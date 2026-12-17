<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Http\Requests\ProfileMigrationStoreRequest;
use App\Jobs\ProfilePipeline\ProfileMigrationDeliverMoveActivityPipeline;
use App\Jobs\ProfilePipeline\ProfileMigrationMoveFollowersPipeline;
use App\Models\Profile;
use App\Models\ProfileAlias;
use App\Models\ProfileMigration;
use App\Models\User;
use App\Services\AccountService;
use App\Services\WebfingerService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class MigrationController extends BaseSettingsController
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:read');

        return $this->json($this->format($user));
    }

    public function store(ProfileMigrationStoreRequest $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_unless($this->enabled(), 404);

        $acct = (string) $request->validated('acct');
        $uri = WebfingerService::rawGet($acct);

        if (! $uri) {
            throw ValidationException::withMessages(['acct' => 'The new account you provided is not responding to our requests.']);
        }

        $target = Helpers::profileFetch($uri);

        if (! $target instanceof Profile) {
            throw ValidationException::withMessages(['acct' => 'We could not load the new account. Please try again later.']);
        }

        ProfileAlias::updateOrCreate([
            'profile_id' => $user->profile_id,
            'acct' => $acct,
            'uri' => $uri,
        ]);

        $migration = ProfileMigration::create([
            'profile_id' => $user->profile_id,
            'acct' => $acct,
            'followers_count' => $user->profile->followers_count,
            'target_profile_id' => $target->id,
        ]);

        $user->profile->update([
            'moved_to_profile_id' => $target->id,
            'indexable' => false,
        ]);

        AccountService::del($user->profile_id);
        Cache::forget('pfc:cached-user:wt:'.strtolower($user->profile->username));
        Cache::forget('pfc:cached-user:wot:'.strtolower($user->profile->username));

        Bus::batch([
            [
                new ProfileMigrationDeliverMoveActivityPipeline($migration, $user->profile, $target),
            ],
            [
                new ProfileMigrationMoveFollowersPipeline($user->profile_id, $target->id),
            ],
        ])->onQueue('move')->dispatch();

        return $this->json($this->format($user->fresh()));
    }

    protected function format(User $user): array
    {
        $movedTo = $user->profile->moved_to_profile_id;

        return [
            'enabled' => $this->enabled(),
            'activitypub_enabled' => (bool) config_cache('federation.activitypub.enabled'),
            'recently_migrated' => ProfileMigration::whereProfileId($user->profile_id)
                ->where('created_at', '>', now()->subDays(30))
                ->exists(),
            'moved_to' => $movedTo ? (AccountService::get($movedTo, true) ?: null) : null,
            'aliases_count' => ProfileAlias::whereProfileId($user->profile_id)->count(),
            'profile_url' => $user->profile->permalink(),
        ];
    }

    protected function enabled(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled') && (bool) config_cache('federation.migration');
    }
}
