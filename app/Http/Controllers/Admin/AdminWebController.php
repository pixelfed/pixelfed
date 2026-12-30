<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Instance;
use App\Models\Media;
use App\Models\Profile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

    public function userSection(string $section, $id): RedirectResponse
    {
        return redirect('/i/admin/users/'.(int) $id);
    }

    public function userEdit($id): RedirectResponse
    {
        return redirect('/i/admin/users/'.(int) $id.'?edit=1');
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

    public function profile($id): RedirectResponse
    {
        $profile = Profile::query()->findOrFail((int) $id);

        if ($profile->domain === null) {
            return redirect($profile->user_id ? '/i/admin/users/'.(int) $profile->user_id : '/i/admin/users');
        }

        return redirect('/i/admin/users/remote/'.(int) $profile->id);
    }

    public function media(Request $request): RedirectResponse
    {
        return redirect(in_array($request->query('layout'), ['banned', 'addbanned'], true) ? '/i/admin/posts?blocked=1' : '/i/admin/posts');
    }

    public function mediaShow($id): RedirectResponse
    {
        $media = Media::query()->find((int) $id);

        return redirect($media && $media->status_id ? '/i/admin/posts?id='.(int) $media->status_id : '/i/admin/posts');
    }
}
