<?php

namespace App\Http\Controllers;

use App\Services\WebUiUrls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function showForm(Request $request): RedirectResponse
    {
        $type = (string) $request->query('type', '');
        $id = (string) $request->query('id', '');

        if (! ctype_digit($id)) {
            return redirect('/');
        }

        $url = match ($type) {
            'post', 'comment' => WebUiUrls::postById($id),
            'user' => WebUiUrls::profileById($id),
            'group' => '/groups/'.$id,
            default => null,
        };

        if (! $url) {
            return redirect('/');
        }

        return redirect($type === 'group' ? $url : $url.'?report=1');
    }
}
