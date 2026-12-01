<?php

namespace App\Http\Middleware;

use App\Services\AccountSuspensionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SuspendedAccount
{
    public const MESSAGE = 'This account is suspended.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->status !== AccountSuspensionService::STATUS) {
            return $next($request);
        }

        if ($request->hasSession()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['error' => self::MESSAGE], 403);
        }

        return redirect('/login')->with('error', self::MESSAGE);
    }
}
