<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LandingController extends Controller
{
    public function directoryRedirect(Request $request): RedirectResponse
    {
        return redirect($request->user() ? '/search' : '/');
    }

    public function exploreRedirect(Request $request): RedirectResponse
    {
        return redirect($request->user() ? '/search' : '/');
    }

    public function getDirectoryApi(Request $request)
    {
        abort_if((bool) config_cache('instance.landing.show_directory') === false, 404);

        return [];
    }
}
