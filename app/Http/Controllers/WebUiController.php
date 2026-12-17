<?php

namespace App\Http\Controllers;

use App\Services\PublicContentService;
use App\Services\StarterKitService;
use App\Services\WebUiMeta;
use App\Services\WebUiUrls;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WebUiController extends Controller
{
    public function show(): View
    {
        return view('webui');
    }

    public function redirect(Request $request): RedirectResponse
    {
        $to = (string) $request->route('to');
        $query = $request->getQueryString();

        return redirect($query ? $to.'?'.$query : $to);
    }

    public function parentalManage(Request $request, string $id): RedirectResponse
    {
        return redirect('/settings/parental-controls/manage/'.$id);
    }

    public function discover(): View
    {
        return view('webui', ['meta' => WebUiMeta::page('Discover', '/discover', 'A curated feed of posts you might have missed on '.WebUiMeta::siteName().'.')]);
    }

    public function starterKits(): Response
    {
        if (! StarterKitService::enabled()) {
            return response()->view('webui', ['meta' => WebUiMeta::notFound()], 404);
        }

        return response()->view('webui', ['meta' => WebUiMeta::page('Starter kits', '/kits', 'People worth following, put together by people on '.WebUiMeta::siteName().'.')]);
    }

    public function discoverCategory(string $slug): RedirectResponse
    {
        return redirect('/discover?feed='.rawurlencode($slug), 301);
    }

    public function tag(Request $request, string $name): View
    {
        $tag = PublicContentService::hashtag($name);

        return view('webui', ['meta' => WebUiMeta::tag($tag ?? $name)]);
    }

    public function searchResults(Request $request): RedirectResponse
    {
        $q = trim((string) $request->query('q', ''));

        return redirect($q === '' ? '/search' : '/search?'.http_build_query(['q' => $q]));
    }

    public function directThread(Request $request, string $id): RedirectResponse
    {
        return redirect(WebUiUrls::messagesWith((int) $request->user()->profile_id, $id));
    }

    public function followRequests(): RedirectResponse
    {
        return redirect('/notifications?requests=1');
    }
}
