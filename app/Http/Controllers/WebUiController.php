<?php

namespace App\Http\Controllers;

use App\Services\WebUiUrls;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

    public function tag(Request $request, string $name): RedirectResponse|View
    {
        if (! $request->user()) {
            return redirect('/discover/tags/'.rawurlencode($name));
        }

        return view('webui');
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
