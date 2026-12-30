<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Models\Story;
use App\Services\FollowerService;
use App\Services\UserRoleService;
use App\Services\WebUiMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoryPageController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function show(Request $request, string $username): View
    {
        $this->ensureEnabled();

        $profile = Profile::query()->whereNull(['domain', 'status'])->where('username', $username)->firstOrFail();

        return $this->viewer($request, $profile, '/stories/'.$profile->username);
    }

    public function remote(Request $request, string $id): RedirectResponse|View
    {
        $this->ensureEnabled();
        abort_unless(ctype_digit($id), 404);

        $profile = Profile::query()->whereNull('status')->where('id', (int) $id)->firstOrFail();

        if ($profile->domain === null) {
            return redirect('/stories/'.$profile->username);
        }

        return $this->viewer($request, $profile, '/i/rs/'.$profile->id);
    }

    public function compose(Request $request): View
    {
        $this->ensureEnabled();
        abort_if(UserRoleService::denies($request->user(), 'can-use-stories'), 403, 'Invalid permissions for this action');

        return view('webui', ['meta' => WebUiMeta::page('New story', '/i/stories/new')]);
    }

    public function mine(Request $request): RedirectResponse
    {
        $this->ensureEnabled();

        $user = $request->user();

        return redirect($this->hasActiveStories((int) $user->profile_id) ? '/stories/'.$user->username : '/i/stories/new');
    }

    protected function viewer(Request $request, Profile $profile, string $path): View
    {
        $viewer = (int) $request->user()->profile_id;

        $owner = (int) $profile->id;

        abort_if($owner !== $viewer && ! FollowerService::follows((string) $viewer, (string) $owner), 404);
        abort_unless($this->hasActiveStories($owner), 404);

        return view('webui', ['meta' => WebUiMeta::stories($path)]);
    }

    protected function hasActiveStories(int $profileId): bool
    {
        return Story::whereProfileId($profileId)
            ->whereActive(true)
            ->where('expires_at', '>', now())
            ->exists();
    }

    protected function ensureEnabled(): void
    {
        abort_unless((bool) config_cache('instance.stories.enabled'), 404);
    }
}
