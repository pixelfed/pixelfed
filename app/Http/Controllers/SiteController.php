<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Services\AccountService;
use App\Services\FollowerService;
use App\Services\SitePageService;
use App\Support\LocalPath;
use App\Util\ActivityPub\Helpers;
use App\Util\Localization\Localization;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;

class SiteController extends Controller
{
    public function home(Request $request)
    {
        if ($request->user() !== null) {
            return $this->homeTimeline($request);
        }

        return $this->homeGuest();
    }

    public function homeGuest(): View
    {
        return view('site.index');
    }

    public function homeTimeline(Request $request): View
    {
        return view('webui');
    }

    public function changeLocale(Request $request, $locale): RedirectResponse
    {
        $locale = Localization::normalizeLocale($locale);
        $locales = Localization::languages();
        if (in_array($locale, $locales)) {
            if ($request->user()) {
                $user = $request->user();
                $user->language = $locale;
                $user->save();
            }
            session()->put('locale', $locale);
        }

        if ($next = LocalPath::from($request->query('next'))) {
            return redirect($next);
        }

        return redirect(route('site.language'));
    }

    public function about(): View
    {
        return view('webui');
    }

    public function language(): View
    {
        return view('site.language');
    }

    public function communityGuidelines(): View
    {
        return view('webui');
    }

    public function privacy(): View
    {
        return view('webui');
    }

    public function terms(): View
    {
        return view('webui');
    }

    public function redirectUrl(Request $request): View
    {
        abort_if(! $request->user(), 404);
        $this->validate($request, [
            'url' => 'required|url',
        ]);
        $url = request()->input('url');
        abort_if(Helpers::validateUrl($url) == false, 404);

        return view('site.redirect', ['url' => $url]);
    }

    public function followIntent(Request $request): View
    {
        $this->validate($request, [
            'user' => 'string|min:1|max:30|exists:users,username',
        ]);
        $profile = Profile::whereUsername($request->input('user'))->firstOrFail();
        $user = $request->user();
        abort_if($user && $profile->id == $user->profile_id, 404);
        $following = $user != null ? FollowerService::follows($user->profile_id, $profile->id) : false;

        return view('site.intents.follow', ['profile' => $profile, 'user' => $user, 'following' => $following]);
    }

    public function profile(Request $request, string $username): RedirectResponse|Response|View
    {
        if (! $request->user() || $request->wantsJson()) {
            $profile = Profile::query()->where('username', $username)->first();
            abort_unless($profile && $profile->domain === null, 404);

            return redirect($profile->url());
        }

        if (! AccountService::usernameToId($username)) {
            return response()->view('webui', [], 404);
        }

        return view('webui');
    }

    public function remoteProfile(Request $request, string $username, string $domain): RedirectResponse|Response|View
    {
        if (strtolower($domain) === strtolower((string) config('pixelfed.domain.app'))) {
            return redirect('/@'.$username);
        }

        $profile = Profile::query()->where('username', '@'.$username.'@'.$domain)->first();

        if (! $request->user() || $request->wantsJson()) {
            abort_unless($profile, 404);

            return redirect($profile->url());
        }

        return $profile ? view('webui') : response()->view('webui', [], 404);
    }

    public function legalNotice(): View
    {
        abort_unless(SitePageService::get('legal-notice'), 404);

        return view('webui');
    }

    public function curatedOnboarding(Request $request): RedirectResponse|View
    {
        if ($request->user()) {
            return redirect('/');
        }

        $regOpen = (bool) config_cache('pixelfed.open_registration');
        $curOnboarding = (bool) config_cache('instance.curated_registration.enabled');
        $curOnlyClosed = (bool) config('instance.curated_registration.state.only_enabled_on_closed_reg');
        if ($regOpen) {
            if ($curOnlyClosed) {
                return redirect('/register');
            }
        } else {
            if (! $curOnboarding) {
                return redirect('/');
            }
        }

        return view('auth.curated-register.index', ['step' => $this->curatedStep($request)]);
    }

    protected function curatedStep(Request $request): int
    {
        $errors = $request->session()->get('errors');

        if (! $errors instanceof ViewErrorBag) {
            return 1;
        }

        $bag = $errors->getBag('default');

        if ($bag->has('dob') || $bag->has('step')) {
            return 1;
        }

        return match ((int) $request->session()->get('cur-step')) {
            1 => 2,
            2 => 3,
            default => 1,
        };
    }
}
