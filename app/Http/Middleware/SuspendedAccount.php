<?php

namespace App\Http\Middleware;

use App\Services\AccountSuspensionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SuspendedAccount
{
    public const MESSAGE = 'This account is suspended.';

    public const PAGE = '/i/suspended';

    public const ALLOWED = ['i/suspended', 'i/suspended/*', 'logout', 'i/lang/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->status !== AccountSuspensionService::STATUS) {
            return $next($request);
        }

        if (! $request->is('api/*') && $request->is(...self::ALLOWED)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['error' => self::MESSAGE, 'suspended' => true], 403);
        }

        return redirect(self::PAGE);
    }
}
