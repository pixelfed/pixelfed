<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Admin\StaffService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class Staff
{
    public function handle(Request $request, Closure $next, ?string $area = null): Response
    {
        $user = $request->user();

        $allowed = $user instanceof User && ($area ? StaffService::can($user, $area) : StaffService::isStaff($user));

        if ($allowed) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            abort(403, 'You do not have access to this part of the admin.');
        }

        if (! $user) {
            return redirect()->guest('/login');
        }

        return redirect(config('app.url'));
    }
}
