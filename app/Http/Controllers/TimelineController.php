<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TimelineController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function local(Request $request): RedirectResponse
    {
        return redirect('/?feed=local');
    }

    public function network(Request $request): RedirectResponse
    {
        return redirect(config('federation.network_timeline') ? '/?feed=network' : '/');
    }
}
