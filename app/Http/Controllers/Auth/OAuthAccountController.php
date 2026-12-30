<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LinkedAccountService;
use App\Support\LocalPath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OAuthAccountController extends Controller
{
    public function switch(Request $request): RedirectResponse
    {
        $this->validate($request, [
            'id' => 'required|integer|min:1',
            'return' => 'required|string|max:'.LocalPath::MAX_LENGTH,
        ]);

        $return = LocalPath::from($request->input('return'));

        abort_if($return === null || parse_url($return, PHP_URL_PATH) !== '/oauth/authorize', 422);

        $result = LinkedAccountService::switchTo($request, (int) $request->input('id'));

        if ($result['reason'] === 'needs_login') {
            return redirect()->route('login', ['add' => 1, 'account' => (int) $request->input('id'), 'next' => $return]);
        }

        return redirect($return);
    }
}
