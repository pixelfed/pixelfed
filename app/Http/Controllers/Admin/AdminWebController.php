<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Instance;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminWebController extends Controller
{
    public function index(): View
    {
        return view('webui');
    }

    public function report($id): RedirectResponse
    {
        return redirect('/i/admin/reports?id='.(int) $id);
    }

    public function autospamItem($id): RedirectResponse
    {
        return redirect('/i/admin/autospam?id='.(int) $id);
    }

    public function appeal($id): RedirectResponse
    {
        return redirect('/i/admin/appeals?id='.(int) $id);
    }

    public function user($id): RedirectResponse
    {
        return redirect('/i/admin/users/'.(int) $id);
    }

    public function post($id): RedirectResponse
    {
        return redirect('/i/admin/posts?id='.(int) $id);
    }

    public function server($id): RedirectResponse
    {
        $instance = Instance::query()->findOrFail((int) $id);

        return redirect('/i/admin/servers/'.rawurlencode(strtolower($instance->domain)));
    }

    public function newsroom($id): RedirectResponse
    {
        return redirect('/i/admin/newsroom?id='.(int) $id);
    }

    public function application($id): RedirectResponse
    {
        return redirect('/i/admin/onboarding?id='.(int) $id);
    }

    public function message($id): RedirectResponse
    {
        return redirect('/i/admin/messages?id='.(int) $id);
    }
}
