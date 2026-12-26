<?php

namespace App\Services\Account;

use App\Models\RemoteAuthInstance;
use App\Services\Federation\FederationPolicy;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RemoteAuthService
{
    const CACHE_KEY = 'pf:services:remoteauth:';

    private const MAX_BYTES = 2097152;

    public static function getConfig()
    {
        return json_encode([
            'default_only' => config('remote-auth.mastodon.domains.only_default'),
            'custom_only' => config('remote-auth.mastodon.domains.only_custom'),
        ]);
    }

    public static function getMastodonClient($domain)
    {
        if (! FederationPolicy::allows($domain)) {
            return false;
        }

        if (RemoteAuthInstance::whereDomain($domain)->exists()) {
            return RemoteAuthInstance::whereDomain($domain)->first();
        }

        $client = self::client($domain);

        if (! $client) {
            return false;
        }

        try {
            $res = $client->asForm()->throw()->timeout(10)->post('/api/v1/apps', [
                'client_name' => config('pixelfed.domain.app', 'pixelfed'),
                'redirect_uris' => url('/auth/mastodon/callback'),
                'scopes' => 'read',
                'website' => 'https://pixelfed.org',
            ]);

            if (! $res->ok()) {
                return false;
            }
        } catch (RequestException|ConnectionException|\Exception) {
            return false;
        }

        $body = $res->json();

        if (! $body || ! isset($body['client_id'])) {
            return false;
        }

        $raw = RemoteAuthInstance::updateOrCreate([
            'domain' => $domain,
        ], [
            'client_id' => $body['client_id'],
            'client_secret' => $body['client_secret'],
            'redirect_uri' => $body['redirect_uri'],
        ]);

        return $raw;
    }

    public static function getToken($domain, $code)
    {
        $raw = RemoteAuthInstance::whereDomain($domain)->first();
        if (! $raw || ! $raw->active || $raw->banned || ! FederationPolicy::allows($domain)) {
            return false;
        }

        $client = self::client($domain);

        if (! $client) {
            return false;
        }

        try {
            $res = $client->asForm()->timeout(20)->retry(3, 750)->post('/oauth/token', [
                'code' => $code,
                'grant_type' => 'authorization_code',
                'client_id' => $raw->client_id,
                'client_secret' => $raw->client_secret,
                'redirect_uri' => $raw->redirect_uri,
                'scope' => 'read',
            ]);
        } catch (RequestException|ConnectionException|\Exception) {
            return false;
        }

        return $res;
    }

    public static function getVerifyCredentials($domain, $code)
    {
        $raw = RemoteAuthInstance::whereDomain($domain)->first();
        if (! $raw || ! $raw->active || $raw->banned || ! FederationPolicy::allows($domain)) {
            return false;
        }

        $client = self::client($domain);

        if (! $client) {
            return false;
        }

        try {
            $res = $client->withToken($code)->timeout(20)->retry(3, 750)->get('/api/v1/accounts/verify_credentials');
            if (! $res->ok()) {
                return false;
            }
        } catch (RequestException|ConnectionException|\Exception) {
            return false;
        }

        return $res->json();
    }

    public static function getFollowing($domain, $code, $id)
    {
        $raw = RemoteAuthInstance::whereDomain($domain)->first();
        if (! $raw || ! $raw->active || $raw->banned || ! FederationPolicy::allows($domain)) {
            return false;
        }

        $path = '/api/v1/accounts/'.$id.'/following?limit=80';
        $key = self::CACHE_KEY.'get-following:code:'.substr($code, 0, 16).substr($code, -5).':domain:'.$domain.':id:'.$id;

        return Cache::remember($key, 3600, function () use ($domain, $path, $code) {
            $client = self::client($domain);

            if (! $client) {
                return false;
            }

            try {
                $res = $client->withToken($code)->timeout(20)->retry(3, 750)->get($path);
                if (! $res->ok()) {
                    return false;
                }
            } catch (RequestException|ConnectionException|\Exception) {
                return false;
            }

            return $res->json();
        });
    }

    private static function client($domain): ?PendingRequest
    {
        $url = Helpers::validateUrl('https://'.$domain);
        $options = $url ? Helpers::pinnedOptions($url, self::MAX_BYTES) : null;

        return $options ? Http::baseUrl($url)->withOptions($options) : null;
    }

    public static function isDomainCompatible($domain = false)
    {
        if (! $domain) {
            return false;
        }

        return Cache::remember(self::CACHE_KEY.'domain-compatible:'.$domain, 14400, function () use ($domain) {
            try {
                $res = Http::timeout(20)->retry(3, 750)->get('https://beagle.pixelfed.net/api/v1/raa/domain?domain='.$domain);
                if (! $res->ok()) {
                    return false;
                }

                $json = $res->json();

                // Check the presence of the `compatible` KEY (not values) and
                // fail closed when the body is not decodable JSON. in_array()
                // searches values and throws a TypeError on a null body.
                if (! $json || ! isset($json['compatible'])) {
                    return false;
                }

                return $json['compatible'];
            } catch (RequestException|ConnectionException|\Exception) {
                return false;
            }
        });
    }

    public static function lookupWebfingerUses($wf)
    {
        try {
            $res = Http::timeout(20)->retry(3, 750)->get('https://beagle.pixelfed.net/api/v1/raa/lookup?webfinger='.$wf);
            if (! $res->ok()) {
                return false;
            }
        } catch (RequestException|ConnectionException|\Exception) {
            return false;
        }
        $json = $res->json();
        if (! $json || ! isset($json['count'])) {
            return false;
        }

        return $json['count'];
    }

    public static function submitToBeagle($ow, $ou, $dw, $du)
    {
        try {
            $url = 'https://beagle.pixelfed.net/api/v1/raa/submit';
            $res = Http::throw()->timeout(10)->get($url, [
                'ow' => $ow,
                'ou' => $ou,
                'dw' => $dw,
                'du' => $du,
            ]);

            if (! $res->ok()) {
                return;
            }
        } catch (RequestException|ConnectionException|\Exception) {
            return;
        }

    }
}
