<?php

namespace App\Http\Middleware;

use App\Services\OauthAppUsageService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TrackOauthAppUsage
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $request->bearerToken() || $response->getStatusCode() >= 400) {
            return;
        }

        try {
            $user = $request->user();
            $token = $user?->token();

            if ($token instanceof AccessToken && $token->oauth_client_id) {
                OauthAppUsageService::touch((int) $token->oauth_client_id, (int) $user->id);
            }
        } catch (Throwable) {
        }
    }
}
