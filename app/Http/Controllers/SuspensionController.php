<?php

namespace App\Http\Controllers;

use App\Models\AccountSuspension;
use App\Models\User;
use App\Services\Account\AccountExportService;
use App\Services\AccountSuspensionService;
use App\Services\Admin\AdminPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuspensionController extends Controller
{
    public const EXPORTS = [
        'account' => 'Profile',
        'statuses' => 'Posts',
        'followers' => 'Followers',
        'following' => 'Following',
        'mutes-blocks' => 'Mutes and blocks',
    ];

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->suspended($request);

        if (! $user) {
            return redirect('/');
        }

        $suspension = $this->suspension($user);
        $rules = json_decode((string) config_cache('app.rules'), true);

        return view('account.suspended', [
            'user' => $user,
            'suspension' => $suspension,
            'appeal' => AccountSuspensionService::appealState($suspension),
            'email' => AdminPresenter::maskEmail($user->email),
            'rules' => is_array($rules) ? array_values(array_filter($rules, 'is_string')) : [],
            'exports' => self::EXPORTS,
            'canDelete' => (bool) config('pixelfed.account_deletion') && ! $user->is_admin,
            'deleteDays' => AccountSuspensionService::DELETE_AFTER_DAYS,
            'messageMax' => AccountSuspensionService::MESSAGE_MAX,
        ]);
    }

    public function appeal(Request $request): RedirectResponse
    {
        $user = $this->suspended($request);

        abort_unless($user, 403);

        $data = $request->validate([
            'message' => 'required|string|min:10|max:'.AccountSuspensionService::MESSAGE_MAX,
        ]);

        $this->suspension($user);
        $result = AccountSuspensionService::appeal($user, $data['message']);

        if (is_string($result)) {
            return redirect(route('account.suspended'))->withErrors(['message' => $result])->withInput();
        }

        return redirect(route('account.suspended'))->with('status', __('Your appeal was sent.'));
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $this->suspended($request);

        abort_unless($user && $user->profile, 403);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::EXPORTS))],
            'export_password' => 'required|string|max:1000',
        ]);

        $this->checkPassword($user, $data['export_password'], 'export_password');

        return AccountExportService::download($user->profile, $data['type']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $this->suspended($request);

        abort_unless($user, 403);

        $data = $request->validate([
            'delete_password' => 'required|string|max:1000',
            'confirm' => 'accepted',
        ]);

        $this->checkPassword($user, $data['delete_password'], 'delete_password');
        $this->suspension($user);

        if ($error = AccountSuspensionService::requestDeletion($user)) {
            return redirect(route('account.suspended'))->withErrors(['delete_password' => $error]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('status', __('Your account will be deleted on :date.', [
            'date' => now()->addDays(AccountSuspensionService::DELETE_AFTER_DAYS)->toFormattedDateString(),
        ]));
    }

    protected function suspended(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User && $user->status === AccountSuspensionService::STATUS ? $user : null;
    }

    protected function suspension(User $user): AccountSuspension
    {
        return AccountSuspensionService::active($user) ?? AccountSuspension::query()->create([
            'user_id' => $user->id,
            'profile_id' => $user->profile_id,
            'appealable' => true,
        ]);
    }

    protected function checkPassword(User $user, string $password, string $field): void
    {
        if (! Hash::check($password, (string) $user->password)) {
            throw ValidationException::withMessages([$field => __('auth.failed')]);
        }
    }
}
