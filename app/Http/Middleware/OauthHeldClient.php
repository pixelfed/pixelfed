<?php

namespace App\Http\Middleware;

use App\Services\OauthAppService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class OauthHeldClient
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $clientId = $request->query('client_id');

        if (! is_string($clientId) || ! ctype_digit($clientId)) {
            return $next($request);
        }

        try {
            $client = DB::table('oauth_clients')->where('id', $clientId)->first(['name', 'pf_hold']);
        } catch (Throwable) {
            return $next($request);
        }

        if (! $client || ! in_array($client->pf_hold, [OauthAppService::HOLD_REVIEW, OauthAppService::HOLD_REVOKED], true)) {
            return $next($request);
        }

        return response()->view('auth.oauth.held', [
            'name' => OauthAppService::cleanName((string) $client->name),
            'held' => $client->pf_hold,
        ], 403);
    }
}
