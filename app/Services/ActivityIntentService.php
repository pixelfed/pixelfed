<?php

namespace App\Services;

use App\Models\Instance;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ActivityIntentService
{
    public const REL = 'https://w3id.org/fep/3b86/';

    public const SUBSCRIBE_REL = 'http://ostatus.org/schema/1.0/subscribe';

    public const USED = ['Follow', 'Like', 'Announce', 'Create', 'Object'];

    public const PAGES = ['follow', 'like', 'announce', 'create'];

    public const MAX_TEMPLATE = 2000;

    public const MAX_BYTES = 65536;

    public const MAX_REDIRECTS = 2;

    public const TIMEOUT = 8;

    public const CONNECT_TIMEOUT = 4;

    public static function enabled(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled')
            && (bool) config('federation.activity_intents.enabled', true);
    }

    /**
     * @return array<int, array{rel: string, template: string}>
     */
    public static function links(): array
    {
        if (! self::enabled()) {
            return [];
        }

        $base = 'https://'.config_cache('pixelfed.domain.app');
        $back = 'on-success={on-success}&on-cancel={on-cancel}';

        return [
            ['rel' => self::REL.'Follow', 'template' => $base.'/i/intents/follow?object={object}&'.$back],
            ['rel' => self::REL.'Like', 'template' => $base.'/i/intents/like?object={object}&'.$back],
            ['rel' => self::REL.'Announce', 'template' => $base.'/i/intents/announce?object={object}&'.$back],
            ['rel' => self::REL.'Create', 'template' => $base.'/i/intents/create?inReplyTo={inReplyTo}&content={content}&'.$back],
            ['rel' => self::REL.'Object', 'template' => $base.'/authorize_interaction?uri={object}'],
        ];
    }

    public static function parseHandle(mixed $input): ?string
    {
        if (! is_string($input)) {
            return null;
        }

        $value = trim($input);

        if (str_starts_with(strtolower($value), 'acct:')) {
            $value = substr($value, 5);
        }

        $value = ltrim($value, '@');

        if (! preg_match('/^([A-Za-z0-9_.\-]{1,64})@([A-Za-z0-9.\-]{4,253})$/', $value, $match)) {
            return null;
        }

        $domain = rtrim(strtolower($match[2]), '.');

        if (! preg_match('/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?$/', $domain)) {
            return null;
        }

        return $match[1].'@'.$domain;
    }

    public function lookup(mixed $input): array
    {
        $handle = self::parseHandle($input);

        if (! $handle) {
            return ['error' => 'invalid'];
        }

        [, $domain] = explode('@', $handle, 2);

        if (Helpers::isAppDomain($domain)) {
            return ['error' => 'local'];
        }

        if (in_array($domain, InstanceService::getBannedDomains(), true)) {
            return ['error' => 'not_found'];
        }

        $webfinger = $this->fetchJson('https://'.$domain.'/.well-known/webfinger?resource='.rawurlencode('acct:'.$handle));

        if (! is_array($webfinger) || ! isset($webfinger['links']) || ! is_array($webfinger['links'])) {
            return ['error' => 'not_found'];
        }

        $intents = [];
        $subscribe = null;
        $avatar = null;

        foreach ($webfinger['links'] as $link) {
            if (! is_array($link) || ! isset($link['rel']) || ! is_string($link['rel'])) {
                continue;
            }

            $rel = $link['rel'];

            if (str_starts_with($rel, self::REL)) {
                $name = substr($rel, strlen(self::REL));
                if (in_array($name, self::USED, true) && ! isset($intents[$name]) && ($template = $this->template($link['template'] ?? null))) {
                    $intents[$name] = $template;
                }

                continue;
            }

            if ($rel === self::SUBSCRIBE_REL && ! $subscribe) {
                $subscribe = $this->template($link['template'] ?? null);

                continue;
            }

            if ($rel === 'http://webfinger.net/rel/avatar' && ! $avatar && is_string($link['href'] ?? null) && strlen($link['href']) <= self::MAX_TEMPLATE) {
                $avatar = str_starts_with($link['href'], 'https://') ? (Helpers::validateUrl($link['href']) ?: null) : null;
            }
        }

        if (! $intents && ! $subscribe) {
            return ['error' => 'unsupported', 'domain' => $domain];
        }

        $software = Instance::where('domain', $domain)->value('software');

        return [
            'handle' => $handle,
            'domain' => $domain,
            'avatar' => $avatar,
            'software' => is_string($software) && $software !== '' ? $software : null,
            'intents' => $intents,
            'subscribe' => $subscribe,
        ];
    }

    public function template(mixed $template): ?string
    {
        if (! is_string($template) || $template === '' || strlen($template) > self::MAX_TEMPLATE) {
            return null;
        }

        if (! str_starts_with($template, 'https://') || preg_match('/[\s\x00-\x1f\x7f<>"\\\\]/', $template)) {
            return null;
        }

        $rest = substr($template, 8);
        $cut = strcspn($rest, '/?#');

        if ($cut === 0 || str_contains(substr($rest, 0, $cut), '{') || str_contains(substr($rest, 0, $cut), '@')) {
            return null;
        }

        $stripped = preg_replace('/\{[A-Za-z][A-Za-z\-]{0,31}\}/', 'x', $template);

        if (! is_string($stripped) || str_contains($stripped, '{') || str_contains($stripped, '}')) {
            return null;
        }

        $valid = Helpers::validateUrl($stripped);

        if (! $valid || ! str_starts_with($valid, 'https://')) {
            return null;
        }

        return $template;
    }

    /**
     * @return array<mixed>|null
     */
    protected function fetchJson(string $url): ?array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $safe = Helpers::validateUrl($url);

            if (! is_string($safe) || ! str_starts_with($safe, 'https://')) {
                return null;
            }

            $host = (string) parse_url($safe, PHP_URL_HOST);
            $port = (int) (parse_url($safe, PHP_URL_PORT) ?: 443);
            $ips = $host !== '' ? $this->ips($host) : [];

            if ($ips === []) {
                return null;
            }

            $response = $this->request($safe, $host, $port, $ips);

            if (! $response) {
                return null;
            }

            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                $url = $this->next($safe, (string) $response->header('Location'));

                if (! $url) {
                    return null;
                }

                continue;
            }

            if (! $response->ok()) {
                return null;
            }

            $body = $this->read($response);

            if ($body === null) {
                return null;
            }

            $json = json_decode($body, true, 16);

            return is_array($json) ? $json : null;
        }

        return null;
    }

    /**
     * @param  array<int, string>  $ips
     */
    protected function request(string $url, string $host, int $port, array $ips): ?Response
    {
        $addresses = implode(',', array_map(fn (string $ip) => str_contains($ip, ':') ? '['.$ip.']' : $ip, $ips));

        try {
            return Http::withOptions([
                'allow_redirects' => false,
                'protocols' => ['https'],
                'stream' => true,
                'curl' => [
                    CURLOPT_RESOLVE => [$host.':'.$port.':'.$addresses],
                    CURLOPT_FRESH_CONNECT => true,
                    CURLOPT_FORBID_REUSE => true,
                ],
            ])
                ->withHeaders([
                    'Accept' => 'application/jrd+json, application/json;q=0.9',
                    'User-Agent' => '(Pixelfed/'.config('pixelfed.version').'; +'.config('app.url').')',
                ])
                ->connectTimeout(self::CONNECT_TIMEOUT)
                ->timeout(self::TIMEOUT)
                ->get($url);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function read(Response $response): ?string
    {
        try {
            $stream = $response->toPsrResponse()->getBody();
            $body = '';

            while (! $stream->eof() && strlen($body) <= self::MAX_BYTES) {
                $chunk = $stream->read(8192);

                if ($chunk === '') {
                    break;
                }

                $body .= $chunk;
            }
        } catch (\Throwable) {
            return null;
        }

        return strlen($body) > self::MAX_BYTES ? null : $body;
    }

    protected function next(string $from, string $location): ?string
    {
        $location = trim($location);

        if ($location === '' || strlen($location) > self::MAX_TEMPLATE) {
            return null;
        }

        if (str_starts_with($location, 'https://')) {
            return $location;
        }

        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
            return 'https://'.parse_url($from, PHP_URL_HOST).$location;
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    protected function ips(string $host): array
    {
        return Helpers::resolvePublicIps($host);
    }
}
