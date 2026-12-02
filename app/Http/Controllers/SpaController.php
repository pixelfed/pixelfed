<?php

namespace App\Http\Controllers;

use App\Services\AccountService;
use App\Services\StatusService;
use App\Services\WebUiUrls;
use App\Util\Localization\Localization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use League\CommonMark\CommonMarkConverter;

class SpaController extends Controller
{
    public function index(Request $request, ?string $q = null): RedirectResponse
    {
        $segments = array_values(array_filter(explode('/', (string) $q), fn ($segment) => $segment !== ''));

        return redirect($this->legacyPath($request, $segments));
    }

    /**
     * @param  list<string>  $segments
     */
    protected function legacyPath(Request $request, array $segments): string
    {
        $user = $request->user();

        return match ($segments[0] ?? '') {
            'compose' => '/compose',
            'notifications' => '/notifications',
            'bookmarks' => '/bookmarks',
            'groups' => '/groups',
            'settings', 'language' => '/settings',
            'direct' => $user && ($segments[1] ?? '') === 'thread' && isset($segments[2])
                ? WebUiUrls::messagesWith((int) $user->profile_id, $segments[2])
                : '/messages',
            'profile' => isset($segments[1]) ? ($this->profilePath($request, $segments[1]) ?? '/') : '/',
            'post' => isset($segments[1]) ? (WebUiUrls::postById($segments[1]) ?? '/') : '/',
            'hashtag' => isset($segments[1]) ? WebUiUrls::tag($segments[1]) : '/',
            default => '/',
        };
    }

    protected function profilePath(Request $request, string $id): ?string
    {
        if ($id === 'me') {
            return $request->user() ? WebUiUrls::profileById((int) $request->user()->profile_id) : null;
        }

        if (str_starts_with($id, '@')) {
            $id = (string) AccountService::usernameToId(substr($id, 1));
        }

        return WebUiUrls::profileById($id);
    }

    public function webPost(Request $request, $id): RedirectResponse
    {
        if ($request->user()) {
            $path = WebUiUrls::postById($id);
            abort_unless($path, 404);

            return redirect($path);
        }

        $post = StatusService::get($id, false);

        if ($post && ! in_array($post['visibility'], ['public', 'unlisted'])) {
            return redirect('/login');
        }

        if (
            $post &&
            isset($post['url']) &&
            isset($post['local']) &&
            $post['local'] === true
        ) {
            return redirect($post['url']);
        }

        return redirect('/login');
    }

    public function webProfile(Request $request, $id): RedirectResponse
    {
        if ($request->user()) {
            $path = $this->profilePath($request, (string) $id);
            abort_unless($path, 404);

            return redirect($path);
        }

        $account = AccountService::get($id);

        if ($account && isset($account['url']) && $account['local']) {
            return redirect($account['url']);
        }

        return redirect('/login');
    }

    public function updateLanguage(Request $request): array
    {
        abort_unless(config('exp.spa'), 404);
        abort_unless($request->user(), 404);
        $this->validate($request, [
            'v' => 'required|in:0.1,0.2',
            'l' => 'required|alpha_dash|max:12',
        ]);

        $lang = $request->input('l');
        $user = $request->user();

        abort_if(! in_array($lang, Localization::languages()), 400);

        $user->language = $lang;
        $user->save();
        session()->put('locale', $lang);

        return ['language' => $lang];
    }

    public function getPrivacy(Request $request): array
    {
        abort_unless($request->user(), 404);
        $body = $this->markdownToHtml('views/page/privacy.md');

        return [
            'body' => $body,
        ];
    }

    public function getTerms(Request $request): array
    {
        abort_unless($request->user(), 404);
        $body = $this->markdownToHtml('views/page/terms.md');

        return [
            'body' => $body,
        ];
    }

    protected function markdownToHtml($src, $ttl = 600)
    {
        return Cache::remember(
            'pf:doc_cache:markdown:'.$src,
            $ttl,
            function () use ($src) {
                $path = resource_path($src);
                $file = file_get_contents($path);
                $converter = new CommonMarkConverter;

                return (string) $converter->convertToHtml($file);
            });
    }

    public function usernameRedirect(Request $request, $username): RedirectResponse
    {
        abort_unless($request->user(), 404);
        $path = WebUiUrls::profileById((string) AccountService::usernameToId($username));
        abort_unless($path, 404);

        return redirect($path);
    }

    public function hashtagRedirect(Request $request, $tag): RedirectResponse
    {
        if (! $request->user()) {
            return redirect('/discover/tags/'.rawurlencode($tag));
        }

        return redirect(WebUiUrls::tag($tag));
    }
}
