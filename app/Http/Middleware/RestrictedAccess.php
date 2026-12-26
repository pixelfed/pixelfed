<?php

namespace App\Http\Middleware;

use App\Services\Federation\SignedFetchPolicy;
use App\Services\PublicContentService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RestrictedAccess
{
    public const MESSAGE = 'This server requires an account.';

    public const GUEST_PATHS = [
        'login',
        'login/*',
        'logout',
        'loginAs*',
        'password/*',
        'auth/*',
        'i/confirm-email/*',
        'i/email/unsubscribe/*',
        'i/app-email-verify',
        'i/app-email-resend',
        'oauth/token',
        'oauth/authorize',
        'site/terms',
        'site/privacy',
        'site/legal-notice',
        'site/kb/community-guidelines',
        'e/terms',
        'e/privacy',
        'manifest.json',
        'offline',
        'api/v1/instance',
        'api/v2/instance',
        'api/v1/apps',
        'api/v2/config',
        'api/v1.2/site/pages/*',
        'api/auth/*',
        'api/v1.1/auth/*',
        'api/nodeinfo/*',
        'api/service/health-check',
        '.well-known/*',
        'f/inbox',
        'f/block_sync',
        'users/*/inbox',
        'users/*/followers_synchronization',
        'groups/*/inbox',
        'i/actor',
        'i/actor/*',
        'stories/*/*',
        'storage/*',
    ];

    public const REGISTRATION_PATHS = [
        'register',
        'register/*',
    ];

    private const ACTIVITYPUB_TYPES = ['application/activity+json', 'application/ld+json'];

    public function handle(Request $request, Closure $next, $guard = null)
    {
        if (! PublicContentService::restricted() || self::signedIn($guard)) {
            return $next($request);
        }

        if (self::open($request->path(), (bool) config('pixelfed.open_registration'))) {
            return self::noindex($next($request));
        }

        if (self::wantsActivityPub($request)) {
            $response = $next($request);

            return SignedFetchPolicy::isActivityPub($response) ? self::noindex($response) : self::deny($request);
        }

        return self::deny($request);
    }

    public static function open(string $path, bool $registration): bool
    {
        $path = trim($path, '/');
        $patterns = $registration ? [...self::GUEST_PATHS, ...self::REGISTRATION_PATHS] : self::GUEST_PATHS;

        foreach ($patterns as $pattern) {
            if (self::matches($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    public static function matches(string $pattern, string $path): bool
    {
        if ($pattern === $path) {
            return true;
        }

        $regex = '#^'.str_replace('\*', '.*', preg_quote($pattern, '#')).'\z#u';

        return preg_match($regex, $path) === 1;
    }

    public static function wantsActivityPub(Request $request): bool
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        $accept = strtolower((string) $request->header('Accept'));

        foreach (self::ACTIVITYPUB_TYPES as $type) {
            if (str_contains($accept, $type)) {
                return true;
            }
        }

        return false;
    }

    private static function signedIn(?string $guard): bool
    {
        foreach (array_unique(array_filter([$guard, 'web', 'api', 'sanctum'])) as $name) {
            try {
                if (Auth::guard($name)->check()) {
                    return true;
                }
            } catch (Throwable) {
            }
        }

        return false;
    }

    private static function deny(Request $request): Response
    {
        if ($request->is('api/*') || $request->expectsJson() || self::wantsActivityPub($request) || ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return self::noindex(response()->json(['error' => self::MESSAGE], 401));
        }

        return self::noindex(redirect()->guest('/login'));
    }

    private static function noindex(mixed $response): mixed
    {
        if ($response instanceof Response) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
