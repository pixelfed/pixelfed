<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\RegisterController;
use App\Models\ParentalControls;
use App\Models\User;
use App\Models\UserRoles;
use App\Services\UserRoleService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Sleep;

class ParentalControlsController extends Controller
{
    public function authPreflight($request, $maxUserCheck = false, $authCheck = true): void
    {
        if ($authCheck) {
            abort_unless($request->user(), 404);
            abort_unless($request->user()->has_roles === 0, 404);
        }
        abort_unless(config('instance.parental_controls.enabled'), 404);
        if (config_cache('pixelfed.open_registration') == false) {
            abort_if(config('instance.parental_controls.limits.respect_open_registration'), 404);
        }
        if ($maxUserCheck == true) {
            $hasLimit = config('pixelfed.enforce_max_users');
            if ($hasLimit) {
                $count = User::where(function ($q) {
                    return $q->whereNull('status')->orWhereNotIn('status', ['deleted', 'delete']);
                })->count();
                $limit = (int) config('pixelfed.max_users');

                abort_if($limit && $limit <= $count, 404);
            }
        }
    }

    public function inviteRegister(Request $request, $id, $code): View
    {
        if ($request->user()) {
            $title = 'You cannot complete this action on this device.';
            $body = 'Please log out or use a different device or browser to complete the invitation registration.';

            return view('errors.custom', ['title' => $title, 'body' => $body]);
        }

        $this->authPreflight($request, true, false);

        $pc = ParentalControls::whereRaw('verify_code = BINARY ?', $code)->whereNull(['email_verified_at', 'child_id'])->findOrFail($id);
        abort_unless(User::whereId($pc->parent_id)->exists(), 404);

        return view('settings.parental-controls.invite-register-form', ['pc' => $pc]);
    }

    public function inviteRegisterStore(Request $request, $id, $code): RedirectResponse|View
    {
        if ($request->user()) {
            $title = 'You cannot complete this action on this device.';
            $body = 'Please log out or use a different device or browser to complete the invitation registration.';

            return view('errors.custom', ['title' => $title, 'body' => $body]);
        }

        $this->authPreflight($request, true, false);

        $pc = ParentalControls::whereRaw('verify_code = BINARY ?', $code)->whereNull('email_verified_at')->findOrFail($id);

        $fields = $request->all();
        $fields['email'] = $pc->email;
        $defaults = UserRoleService::defaultRoles();
        $validator = (new RegisterController)->validator($fields);
        $valid = $validator->validate();
        abort_if(! $valid, 404);
        event(new Registered($user = (new RegisterController)->create($fields)));
        Sleep::sleep(5);
        $user->has_roles = true;
        $user->parent_id = $pc->parent_id;
        if (config('instance.parental_controls.limits.auto_verify_email')) {
            $user->email_verified_at = now();
            $user->save();
            Sleep::sleep(3);
        } else {
            $user->save();
            Sleep::sleep(3);
        }
        $ur = UserRoles::updateOrCreate([
            'user_id' => $user->id,
        ], [
            'roles' => UserRoleService::mapInvite($user->id, $pc->permissions),
        ]);
        $pc->email_verified_at = now();
        $pc->child_id = $user->id;
        $pc->save();
        Sleep::sleep(2);
        Auth::guard()->login($user);

        return redirect('/');
    }
}
