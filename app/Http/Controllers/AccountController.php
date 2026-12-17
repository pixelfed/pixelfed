<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Models\UserFilter;
use App\Services\UserFilterService;
use App\Support\LocalPath;
use App\Transformer\Api\Mastodon\v1\AccountTransformer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use League\Fractal;
use League\Fractal\Serializer\ArraySerializer;

class AccountController extends Controller
{
    const FILTER_LIMIT_MUTE_TEXT = 'You cannot mute more than ';

    const FILTER_LIMIT_BLOCK_TEXT = 'You cannot block more than ';

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function confirmPassword(Request $request): View
    {
        // Honor a same-origin return path so XHR callers (e.g. the privacy
        // modal) that hit the 423 JSON branch can round-trip back after
        // confirming. Only relative paths are accepted to avoid open redirects.
        if ($redirect = LocalPath::from($request->input('redirect'))) {
            redirect()->setIntendedUrl($redirect);
        }

        return view('auth.sudo');
    }

    /**
     * Failed sudo-mode confirmations allowed before the session is force
     * logged out and invalidated. Mirrors the pre-refactor DangerZone cap so a
     * stolen session cannot brute-force the password-confirmation endpoint.
     */
    const SUDO_MODE_MAX_ATTEMPTS = 3;

    public function confirmPasswordStore(Request $request): RedirectResponse
    {
        $this->validate($request, [
            'password' => 'required|string|max:500',
        ]);

        if (! Hash::check($request->password, $request->user()->password)) {
            $attempts = (int) $request->session()->get('sudoModeAttempts', 0) + 1;
            $request->session()->put('sudoModeAttempts', $attempts);

            // Hard cap: too many failures ends the session entirely, so a
            // hijacked cookie cannot be used to guess the password at leisure.
            if ($attempts >= self::SUDO_MODE_MAX_ATTEMPTS) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect(route('login'));
            }

            return redirect()
                ->back()
                ->withErrors(['password' => __('auth.failed')]);
        }

        $request->session()->forget('sudoModeAttempts');
        $request->session()->passwordConfirmed();

        return redirect()->intended();
    }

    public function accountRestored(Request $request): void {}

    public function accountMutes(Request $request): JsonResponse
    {
        abort_if(! $request->user(), 403);

        $this->validate($request, [
            'limit' => 'nullable|integer|min:1|max:40',
        ]);

        $user = $request->user();
        $limit = $request->input('limit') ?? 40;

        $mutes = UserFilter::whereUserId($user->profile_id)
            ->whereIn('filterable_type', ['App\Profile', Profile::class])
            ->whereFilterType('mute')
            ->simplePaginate($limit)
            ->pluck('filterable_id');

        $accounts = Profile::find($mutes);
        $fractal = new Fractal\Manager;
        $fractal->setSerializer(new ArraySerializer);
        $resource = new Fractal\Resource\Collection($accounts, new AccountTransformer);
        $res = $fractal->createData($resource)->toArray();
        $url = $request->url();
        $page = $request->input('page', 1);
        $next = $page < 40 ? $page + 1 : 40;
        $prev = $page > 1 ? $page - 1 : 1;
        $links = '<'.$url.'?page='.$next.'&limit='.$limit.'>; rel="next", <'.$url.'?page='.$prev.'&limit='.$limit.'>; rel="prev"';

        return response()->json($res, 200, ['Link' => $links]);
    }

    public function accountBlocks(Request $request): JsonResponse
    {
        abort_if(! $request->user(), 403);

        $this->validate($request, [
            'limit' => 'nullable|integer|min:1|max:40',
            'page' => 'nullable|integer|min:1|max:10',
        ]);

        $user = $request->user();
        $limit = $request->input('limit') ?? 40;

        $blocked = UserFilter::select('filterable_id', 'filterable_type', 'filter_type', 'user_id')
            ->whereUserId($user->profile_id)
            ->whereIn('filterable_type', ['App\Profile', Profile::class])
            ->whereFilterType('block')
            ->simplePaginate($limit)
            ->pluck('filterable_id');

        $profiles = Profile::findOrFail($blocked);
        $fractal = new Fractal\Manager;
        $fractal->setSerializer(new ArraySerializer);
        $resource = new Fractal\Resource\Collection($profiles, new AccountTransformer);
        $res = $fractal->createData($resource)->toArray();
        $url = $request->url();
        $page = $request->input('page', 1);
        $next = $page < 40 ? $page + 1 : 40;
        $prev = $page > 1 ? $page - 1 : 1;
        $links = '<'.$url.'?page='.$next.'&limit='.$limit.'>; rel="next", <'.$url.'?page='.$prev.'&limit='.$limit.'>; rel="prev"';

        return response()->json($res, 200, ['Link' => $links]);
    }

    public function accountBlocksV2(Request $request): JsonResponse
    {
        return response()->json(UserFilterService::blocks($request->user()->profile_id), 200, [], JSON_UNESCAPED_SLASHES);
    }

    public function accountMutesV2(Request $request): JsonResponse
    {
        return response()->json(UserFilterService::mutes($request->user()->profile_id), 200, [], JSON_UNESCAPED_SLASHES);
    }

    public function accountFiltersV2(Request $request): JsonResponse
    {
        return response()->json(UserFilterService::filters($request->user()->profile_id), 200, [], JSON_UNESCAPED_SLASHES);
    }
}
