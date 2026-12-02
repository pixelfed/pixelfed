<?php

namespace App\Http\Controllers;

use App\Services\WebUiUrls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function showAll(Request $request, string $username, string $id): RedirectResponse
    {
        $url = WebUiUrls::postById($id);

        abort_unless($url, 404);

        return redirect($url);
    }
}
