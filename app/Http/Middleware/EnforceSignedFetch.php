<?php

namespace App\Http\Middleware;

use App\Services\ActivityPubSignedFetchService;
use App\Services\Federation\SignedFetchPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSignedFetch
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || ! SignedFetchPolicy::federating()) {
            return $next($request);
        }

        if (
            ActivityPubSignedFetchService::signed($request)
            && (SignedFetchPolicy::serverWide() || SignedFetchPolicy::accountRequires(SignedFetchPolicy::routeOwner($request)))
        ) {
            ActivityPubSignedFetchService::verify($request, true);
        }

        $response = $next($request);

        if (! $response->isSuccessful() || ! SignedFetchPolicy::isActivityPub($response)) {
            return $response;
        }

        $document = SignedFetchPolicy::decode($response);
        $owner = SignedFetchPolicy::owner($request, $document);

        if (! SignedFetchPolicy::required($owner)) {
            return $response;
        }

        $signer = ActivityPubSignedFetchService::verify($request);

        if ($signer === null) {
            if ($document !== null && SignedFetchPolicy::isActor($document)) {
                return $this->json(SignedFetchPolicy::keyOnly($document), 200, 'application/activity+json');
            }

            return $this->json(['error' => 'Request not signed'], 401);
        }

        if (SignedFetchPolicy::hidden($signer, $owner)) {
            return $this->json(['error' => 'Record not found'], 404);
        }

        return $this->private($response);
    }

    private function json(array $data, int $status, string $type = 'application/json'): Response
    {
        return $this->private(response(
            json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $status,
            ['Content-Type' => $type]
        ));
    }

    private function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $vary = array_filter(array_map('trim', explode(',', (string) $response->headers->get('Vary'))));
        $response->headers->set('Vary', implode(', ', array_unique([...$vary, 'Accept', 'Signature'])));

        return $response;
    }
}
