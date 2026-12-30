<?php

namespace App\Services;

use App\Jobs\OauthAppPipeline\OauthAppRevokeTokens;
use App\Models\OauthApp;
use App\Services\Admin\AdminOverviewService;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Throwable;

class OauthAppService
{
    public const OPEN_KEY = 'instance.oauth.open_apps';

    public const REVIEW_KEY = 'instance.oauth.review_apps';

    public const HOLD_REVIEW = 'review';

    public const HOLD_REVOKED = 'revoked';

    public const SCOPES = ['read', 'write', 'follow', 'push', 'admin'];

    public const CLOSED = 'This server is not accepting new apps.';

    public const BLOCKED = 'This app is blocked on this server.';

    public static function open(): bool
    {
        return (bool) config_cache(self::OPEN_KEY);
    }

    public static function review(): bool
    {
        return (bool) config_cache(self::REVIEW_KEY);
    }

    public static function cleanName(string $name): string
    {
        $name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = trim((string) preg_replace('/\s+/u', ' ', strip_tags($name)));

        return mb_substr($name !== '' ? $name : 'Unnamed app', 0, 120);
    }

    public static function website(?string $website): ?string
    {
        $website = trim((string) $website);

        if ($website === '') {
            return null;
        }

        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $website)) {
            $website = 'https://'.$website;
        }

        $host = parse_url($website, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = mb_strtolower(rtrim($host, '.'));

        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return preg_match('/^[a-z0-9.-]+$/', $host) && strlen($host) <= 190 ? $host : null;
    }

    /**
     * @return array<int, string>
     */
    public static function origins(?string $redirect): array
    {
        $out = [];

        foreach (preg_split('/[\s,]+/', (string) $redirect) ?: [] as $uri) {
            $uri = trim($uri);

            if ($uri === '') {
                continue;
            }

            if (strtolower($uri) === 'urn:ietf:wg:oauth:2.0:oob') {
                $out[] = 'oob';

                continue;
            }

            $scheme = parse_url($uri, PHP_URL_SCHEME);

            if (! is_string($scheme) || $scheme === '') {
                continue;
            }

            $scheme = strtolower($scheme);

            if (in_array($scheme, ['http', 'https'], true)) {
                $host = parse_url($uri, PHP_URL_HOST);

                if (! is_string($host) || $host === '') {
                    continue;
                }

                $port = parse_url($uri, PHP_URL_PORT);
                $out[] = $scheme.'://'.strtolower($host).(is_int($port) ? ':'.$port : '');
            } else {
                $out[] = $scheme.':';
            }
        }

        $out = array_values(array_unique($out));
        sort($out);

        return array_slice($out, 0, 10);
    }

    /**
     * @return array{key: string, name: string, website: string|null, redirect: string|null}
     */
    public static function identity(string $name, ?string $website, ?string $redirect, bool $builtin = false): array
    {
        $name = self::cleanName($name);
        $site = self::website($website);
        $origins = self::origins($redirect);

        return [
            'key' => sha1(implode("\n", [$builtin ? 'builtin' : 'app', mb_strtolower($name), $site ?? '', implode(' ', $origins)])),
            'name' => $name,
            'website' => $site,
            'redirect' => $origins ? mb_substr(implode(' ', $origins), 0, 1000) : null,
        ];
    }

    public static function isBuiltin(object $client): bool
    {
        return (bool) ($client->personal_access_client ?? false) || (bool) ($client->password_client ?? false);
    }

    /**
     * @return array{app: OauthApp|null, hold: string|null, error: string|null}
     */
    public static function forRegistration(string $name, ?string $website, ?string $redirect): array
    {
        $identity = self::identity($name, $website, $redirect);
        $app = OauthApp::query()->where('key', $identity['key'])->first();

        if (! $app && $identity['website']) {
            $app = self::adoptLegacy($identity, $name, $redirect);
        }

        if (! $app) {
            if (! self::open()) {
                return ['app' => null, 'hold' => null, 'error' => self::CLOSED];
            }

            $app = self::create($identity, self::review() ? OauthApp::PENDING : OauthApp::APPROVED);
        }

        return match ($app->status) {
            OauthApp::REVOKED => ['app' => null, 'hold' => null, 'error' => self::BLOCKED],
            OauthApp::PENDING => ['app' => $app, 'hold' => self::HOLD_REVIEW, 'error' => null],
            default => ['app' => $app, 'hold' => null, 'error' => null],
        };
    }

    public static function attach(Client $client, bool $existing = false): void
    {
        if ($client->getAttribute('app_id')) {
            return;
        }

        $builtin = self::isBuiltin($client);
        $identity = self::identity((string) $client->getAttribute('name'), null, (string) ($client->getAttribute('redirect') ?? ''), $builtin);
        $app = OauthApp::query()->where('key', $identity['key'])->first();

        if (! $app) {
            $status = ! $existing && ! $builtin && (self::review() || ! self::open()) ? OauthApp::PENDING : OauthApp::APPROVED;
            $app = self::create($identity, $status, $builtin, $client->getAttribute('user_id') ? (int) $client->getAttribute('user_id') : null);
        }

        $hold = $builtin || $client->getAttribute('revoked') ? null : match ($app->status) {
            OauthApp::PENDING => $existing ? null : self::HOLD_REVIEW,
            OauthApp::REVOKED => self::HOLD_REVOKED,
            default => null,
        };

        $update = ['app_id' => $app->id];

        if ($hold) {
            $update['revoked'] = true;
            $update['pf_hold'] = $hold;
        }

        DB::table('oauth_clients')->where('id', $client->getKey())->update($update);
        $client->forceFill($update)->syncOriginal();
    }

    /**
     * @param  array{key: string, name: string, website: string|null, redirect: string|null}  $identity
     */
    public static function create(array $identity, string $status, bool $builtin = false, ?int $userId = null): OauthApp
    {
        $app = OauthApp::query()->createOrFirst(['key' => $identity['key']], [
            'name' => $identity['name'],
            'website' => $identity['website'],
            'redirect' => $identity['redirect'],
            'status' => $status,
            'builtin' => $builtin,
            'user_id' => $userId,
        ]);

        if ($app->wasRecentlyCreated && $status === OauthApp::PENDING) {
            AdminOverviewService::forgetCounts();
        }

        return $app;
    }

    /**
     * @param  array{key: string, name: string, website: string|null, redirect: string|null}  $identity
     */
    private static function adoptLegacy(array $identity, string $name, ?string $redirect): ?OauthApp
    {
        $legacy = self::identity($name, null, $redirect);
        $app = OauthApp::query()->where('key', $legacy['key'])->first();

        if (! $app || $app->website !== null || $app->builtin) {
            return null;
        }

        try {
            $app->forceFill(['key' => $identity['key'], 'website' => $identity['website']])->save();
        } catch (Throwable) {
            return OauthApp::query()->where('key', $identity['key'])->first();
        }

        return $app;
    }

    public static function approve(OauthApp $app, int $actorId): void
    {
        $app->forceFill(['status' => OauthApp::APPROVED, 'reviewed_by' => $actorId, 'reviewed_at' => now()])->save();

        DB::table('oauth_clients')
            ->where('app_id', $app->id)
            ->where('pf_hold', self::HOLD_REVIEW)
            ->update(['revoked' => false, 'pf_hold' => null, 'updated_at' => now()]);

        AdminOverviewService::forgetCounts();
    }

    public static function revoke(OauthApp $app, int $actorId): void
    {
        $app->forceFill(['status' => OauthApp::REVOKED, 'reviewed_by' => $actorId, 'reviewed_at' => now()])->save();

        DB::table('oauth_clients')
            ->where('app_id', $app->id)
            ->where(fn ($query) => $query->where('revoked', false)->orWhere('pf_hold', self::HOLD_REVIEW))
            ->update(['revoked' => true, 'pf_hold' => self::HOLD_REVOKED, 'updated_at' => now()]);

        OauthAppRevokeTokens::dispatch((int) $app->id)->onQueue('low');
        OauthAppUsageService::forget((int) $app->id);
        AdminOverviewService::forgetCounts();
    }

    public static function restore(OauthApp $app, int $actorId): void
    {
        $app->forceFill(['status' => OauthApp::APPROVED, 'reviewed_by' => $actorId, 'reviewed_at' => now()])->save();

        DB::table('oauth_clients')
            ->where('app_id', $app->id)
            ->where('pf_hold', self::HOLD_REVOKED)
            ->update(['revoked' => false, 'pf_hold' => null, 'updated_at' => now()]);

        AdminOverviewService::forgetCounts();
    }

    /**
     * @param  array<int, string>|null  $scopes
     * @return array<int, string>
     */
    public static function topScopes(?array $scopes): array
    {
        $out = [];

        foreach ($scopes ?? [] as $scope) {
            $top = strtolower(explode(':', (string) $scope)[0]);

            if (in_array($top, self::SCOPES, true)) {
                $out[$top] = true;
            }
        }

        return array_values(array_filter(self::SCOPES, fn (string $scope) => isset($out[$scope])));
    }

    /**
     * @param  array<int, string>  $scopes
     */
    public static function addScopes(int $appId, array $scopes): void
    {
        $scopes = self::topScopes($scopes);

        if ($scopes === []) {
            return;
        }

        $app = OauthApp::query()->find($appId);

        if (! $app) {
            return;
        }

        $current = $app->scopes ? explode(' ', $app->scopes) : [];
        $merged = self::topScopes(array_merge($current, $scopes));

        if ($merged !== $current) {
            $app->forceFill(['scopes' => implode(' ', $merged)])->save();
        }
    }

    public static function recordToken(string $tokenId, string $clientId): void
    {
        try {
            $appId = DB::table('oauth_clients')->where('id', $clientId)->value('app_id');

            if (! $appId) {
                return;
            }

            $raw = DB::table('oauth_access_tokens')->where('id', $tokenId)->value('scopes');
            $scopes = is_string($raw) ? json_decode($raw, true) : null;

            self::addScopes((int) $appId, is_array($scopes) ? array_map('strval', $scopes) : []);
        } catch (Throwable) {
        }
    }
}
