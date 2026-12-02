<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Services\PublicContentService;
use App\Services\SitePageService;
use App\Services\WebUiMeta;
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
    public function home(Request $request): View
    {
        if ($request->user() !== null) {
            return view('webui');
        }

        return view('webui', ['meta' => WebUiMeta::home()]);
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
        return view('webui', ['meta' => WebUiMeta::page(__('About'), '/site/about', WebUiMeta::home()->description)]);
    }

    public function language(): View
    {
        return view('site.language');
    }

    public function communityGuidelines(): View
    {
        return view('webui', ['meta' => WebUiMeta::page(__('Community guidelines'), '/site/kb/community-guidelines')]);
    }

    public function privacy(): View
    {
        return view('webui', ['meta' => WebUiMeta::page(__('Privacy policy'), '/site/privacy')]);
    }

    public function terms(): View
    {
        return view('webui', ['meta' => WebUiMeta::page(__('Terms of use'), '/site/terms')]);
    }

    public function redirectUrl(Request $request): View
    {
        abort_if(! $request->user(), 404);
        $this->validate($request, [
            'url' => 'required|url|max:2000',
        ]);
        $url = (string) $request->input('url');
        abort_if(Helpers::validateUrl($url) == false, 404);

        return view('site.redirect', [
            'url' => $url,
            'host' => (string) parse_url($url, PHP_URL_HOST),
        ]);
    }

    public function followIntent(Request $request): RedirectResponse|Response|View
    {
        $this->validate($request, [
            'user' => 'required|string|min:1|max:30',
        ]);

        $profile = PublicContentService::localProfile((string) $request->input('user'));

        if (! $profile || PublicContentService::unavailable($profile, $request->user() === null)) {
            return response()->view('webui', ['meta' => WebUiMeta::notFound()], 404);
        }

        if ($request->user() && (int) $request->user()->profile_id === (int) $profile->id) {
            return redirect('/@'.$profile->username);
        }

        return view('webui', ['meta' => WebUiMeta::profile($profile)]);
    }

    public function profile(Request $request, string $username): RedirectResponse|Response|View
    {
        $profile = PublicContentService::localProfile($username);

        if ($request->wantsJson()) {
            abort_unless($profile, 404);

            return redirect($profile->url());
        }

        if (! $profile) {
            return response()->view('webui', ['meta' => WebUiMeta::notFound()], 404);
        }

        if (PublicContentService::unavailable($profile, $request->user() === null)) {
            return response()->view('webui', ['meta' => WebUiMeta::unavailable()], 404);
        }

        return view('webui', ['meta' => WebUiMeta::profile($profile)]);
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

        return view('webui', ['meta' => WebUiMeta::page(__('Legal notice'), '/site/legal-notice')]);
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
