<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Email\EmailPreferenceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EmailUnsubscribeController extends Controller
{
    public function show(int $user, string $list): View
    {
        return view('email.unsubscribe', [
            'list' => $list,
            'username' => User::query()->findOrFail($user)->username,
            'url' => EmailPreferenceService::unsubscribeUrl($user, $list),
            'done' => ! EmailPreferenceService::wants($user, $list),
        ]);
    }

    public function store(Request $request, int $user, string $list): RedirectResponse|Response
    {
        $account = User::query()->findOrFail($user);

        EmailPreferenceService::set((int) $account->id, $list, false);

        if ($request->input('List-Unsubscribe') === 'One-Click') {
            return response()->noContent();
        }

        return redirect()->to(EmailPreferenceService::unsubscribeUrl((int) $account->id, $list));
    }
}
