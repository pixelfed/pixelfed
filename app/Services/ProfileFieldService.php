<?php

namespace App\Services;

use App\Jobs\ProfilePipeline\VerifyProfileLinks;
use App\Models\Profile;
use App\Models\ProfileField;
use App\Services\Federation\FederationPolicy;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\Validator\UpdatePersonValidator;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProfileFieldService
{
    public const LOCAL_LIMIT = 4;

    public const REMOTE_LIMIT = 8;

    public const NAME_MAX = 255;

    public const VALUE_MAX = 255;

    public const URL_MAX = 2048;

    public const WEBSITE_LABEL = 'Website';

    public const RECHECK_DAYS = 180;

    protected const CACHE_KEY = 'pf:profile-fields:v1:';

    public static function rows(int $pid): array
    {
        return Cache::remember(self::CACHE_KEY.$pid, 86400, function () use ($pid) {
            return ProfileField::query()
                ->where('profile_id', $pid)
                ->orderByRaw('CASE WHEN kind = ? THEN 0 ELSE 1 END', [ProfileField::KIND_WEBSITE])
                ->orderBy('position')
                ->get()
                ->map(fn (ProfileField $field) => [
                    'kind' => $field->kind,
                    'position' => (int) $field->position,
                    'name' => $field->name,
                    'value' => $field->value,
                    'url' => $field->url,
                    'verified_at' => $field->verified_at?->toJSON(),
                    'checked_at' => $field->checked_at?->toJSON(),
                    'check_error' => $field->check_error,
                ])
                ->all();
        });
    }

    public static function forget(int $pid): void
    {
        Cache::forget(self::CACHE_KEY.$pid);
        AccountService::del($pid);
    }

    public static function links(int $pid): array
    {
        return array_map(fn (array $row) => [
            'kind' => $row['kind'],
            'name' => $row['name'],
            'value' => $row['url'] ? self::display($row['url']) : $row['value'],
            'url' => $row['url'],
            'verified_at' => $row['verified_at'],
        ], self::rows($pid));
    }

    public static function settings(Profile $profile): array
    {
        $rows = collect(self::rows((int) $profile->id));
        $website = $rows->firstWhere('kind', ProfileField::KIND_WEBSITE);

        return [
            'website' => [
                'value' => (string) ($profile->website ?? ''),
                'url' => $website['url'] ?? null,
                'state' => $website ? self::state($website) : null,
                'error' => $website['check_error'] ?? null,
                'verified_at' => $website['verified_at'] ?? null,
            ],
            'fields' => $rows
                ->where('kind', ProfileField::KIND_FIELD)
                ->values()
                ->map(fn (array $row) => [
                    'name' => $row['name'],
                    'value' => $row['value'],
                    'url' => $row['url'],
                    'state' => self::state($row),
                    'error' => $row['check_error'],
                    'verified_at' => $row['verified_at'],
                ])
                ->all(),
            'limit' => self::LOCAL_LIMIT,
            'name_max' => self::NAME_MAX,
            'value_max' => self::VALUE_MAX,
            'profile_url' => url('/@'.$profile->username),
        ];
    }

    public static function state(array $row): ?string
    {
        if (! $row['url']) {
            return null;
        }

        if ($row['checked_at'] === null) {
            return 'checking';
        }

        return $row['verified_at'] ? 'verified' : 'unverified';
    }

    public static function mastodonFields(int $pid): array
    {
        return array_map(fn (array $row) => [
            'name' => $row['name'],
            'value' => $row['url'] ? self::html($row['url']) : e($row['value']),
            'verified_at' => $row['verified_at'],
        ], self::rows($pid));
    }

    public static function sourceFields(int $pid): array
    {
        return array_values(array_map(fn (array $row) => [
            'name' => $row['name'],
            'value' => $row['value'],
            'verified_at' => $row['verified_at'],
        ], array_filter(self::rows($pid), fn (array $row) => $row['kind'] === ProfileField::KIND_FIELD)));
    }

    public static function attachment(Profile $profile): array
    {
        return array_map(fn (array $row) => [
            'type' => 'PropertyValue',
            'name' => $row['name'],
            'value' => $row['url'] ? self::html($row['url']) : e($row['value']),
        ], self::rows((int) $profile->id));
    }

    public static function relMeLinks(int $pid): array
    {
        return array_values(array_filter(array_map(
            fn (array $row) => $row['kind'] === ProfileField::KIND_FIELD ? $row['url'] : null,
            self::rows($pid)
        )));
    }

    public static function cleanUrl(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $url = trim($url);

        if ($url === '' || strlen($url) > self::URL_MAX || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }

        if (! preg_match('~^https?://~i', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = Helpers::normalizeHostLoose($parts['host'] ?? null);

        if (! $host || ! str_contains($host, '.')) {
            return null;
        }

        return $url;
    }

    public static function cleanWebsite(mixed $website): ?string
    {
        $website = self::cleanUrl($website);

        if (! $website || strlen($website) > 120) {
            return null;
        }

        $host = Helpers::normalizeHostLoose(parse_url($website, PHP_URL_HOST));

        return FederationPolicy::banned($host) ? null : $website;
    }

    public static function display(string $url): string
    {
        $parts = parse_url($url);
        $host = Helpers::normalizeHostLoose($parts['host'] ?? null) ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim($parts['path'] ?? '', '/');
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return $host.$port.$path.$query;
    }

    public static function html(string $url): string
    {
        $scheme = str_starts_with(strtolower($url), 'https://') ? 'https://' : 'http://';

        return '<a href="'.e($url).'" target="_blank" rel="nofollow noopener noreferrer me" translate="no">'
            .'<span class="invisible">'.$scheme.'</span>'
            .'<span class="">'.e(self::display($url)).'</span>'
            .'<span class="invisible"></span></a>';
    }

    public static function cleanText(mixed $text, int $max): string
    {
        if (! is_string($text)) {
            return '';
        }

        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr($text, 0, $max);
    }

    public static function normalizeLocal(array $fields): array
    {
        $out = [];

        foreach (array_values($fields) as $field) {
            if (! is_array($field)) {
                continue;
            }

            $name = self::cleanText($field['name'] ?? '', self::NAME_MAX);
            $value = self::cleanText($field['value'] ?? '', self::VALUE_MAX);

            if ($name === '' && $value === '') {
                continue;
            }

            $out[] = [
                'name' => $name,
                'value' => $value,
                'url' => self::cleanUrl($value),
            ];

            if (count($out) >= self::LOCAL_LIMIT) {
                break;
            }
        }

        return $out;
    }

    public static function saveLocal(Profile $profile, array $fields): bool
    {
        return self::replace($profile, self::normalizeLocal($fields), [], 'default');
    }

    public static function syncWebsite(Profile $profile): void
    {
        if ($profile->domain !== null) {
            return;
        }

        $pid = (int) $profile->id;
        $url = self::cleanUrl($profile->website);
        $current = ProfileField::query()->where('profile_id', $pid)->where('kind', ProfileField::KIND_WEBSITE)->first();

        if (! $url) {
            if ($current) {
                $current->delete();
                self::forget($pid);
            }

            return;
        }

        if ($current && $current->url === $url) {
            return;
        }

        ProfileField::query()->updateOrCreate(
            ['profile_id' => $pid, 'kind' => ProfileField::KIND_WEBSITE, 'position' => 0],
            [
                'name' => self::WEBSITE_LABEL,
                'value' => mb_substr($url, 0, self::VALUE_MAX),
                'url' => $url,
                'verified_at' => null,
                'checked_at' => null,
                'check_error' => null,
            ]
        );

        self::forget($pid);
        VerifyProfileLinks::dispatch($pid)->onQueue('default');
    }

    public static function parseRemote(mixed $attachment): array
    {
        if (! is_array($attachment)) {
            return [];
        }

        if (isset($attachment['type'])) {
            $attachment = [$attachment];
        }

        $out = [];

        foreach ($attachment as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'PropertyValue') {
                continue;
            }

            $name = self::cleanText($item['name'] ?? '', self::NAME_MAX);
            $raw = is_string($item['value'] ?? null) ? mb_substr($item['value'], 0, 4096) : '';
            $url = self::cleanUrl(self::firstHref($raw) ?? self::cleanText($raw, self::URL_MAX));
            $value = self::cleanText($raw, self::VALUE_MAX);

            if ($name === '' || ($value === '' && ! $url)) {
                continue;
            }

            $out[] = ['name' => $name, 'value' => $value !== '' ? $value : mb_substr((string) $url, 0, self::VALUE_MAX), 'url' => $url];

            if (count($out) >= self::REMOTE_LIMIT) {
                break;
            }
        }

        return $out;
    }

    public static function syncRemote(Profile $profile, array $actor): bool
    {
        if ($profile->domain === null) {
            return false;
        }

        $targets = array_values(array_filter([
            is_string($actor['id'] ?? null) ? $actor['id'] : null,
            ...(UpdatePersonValidator::links($actor['url'] ?? null) ?? []),
        ], 'is_string'));

        return self::replace($profile, self::parseRemote($actor['attachment'] ?? null), $targets, 'low');
    }

    public static function purge(int $pid): void
    {
        ProfileField::query()->where('profile_id', $pid)->delete();
        Cache::forget(self::CACHE_KEY.$pid);
    }

    public static function targets(Profile $profile, array $extra = []): array
    {
        $urls = $extra;

        if ($profile->domain === null) {
            $urls[] = $profile->url();
            $urls[] = $profile->permalink();
            $urls[] = url('/@'.$profile->username);
        } else {
            $urls[] = $profile->remote_url;

            if (preg_match('/^@?([^@\s\/]+)@([^@\s\/]+)$/', (string) $profile->username, $m)) {
                $urls[] = 'https://'.$m[2].'/@'.$m[1];
            }
        }

        return array_values(array_unique(array_filter(array_map(fn ($url) => is_string($url) ? self::matchKey($url) : null, $urls))));
    }

    public static function matchKey(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! isset($parts['host'])) {
            return null;
        }

        $host = Helpers::normalizeHostLoose($parts['host']);

        if (! $host) {
            return null;
        }

        $port = isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true) ? ':'.$parts['port'] : '';

        return strtolower($host.$port.rtrim(rawurldecode($parts['path'] ?? ''), '/'));
    }

    protected static function replace(Profile $profile, array $fields, array $targets, string $queue): bool
    {
        $pid = (int) $profile->id;
        $stale = now()->subDays(self::RECHECK_DAYS);
        $check = false;

        $changed = DB::transaction(function () use ($pid, $fields, $stale, &$check) {
            $existing = ProfileField::query()
                ->where('profile_id', $pid)
                ->where('kind', ProfileField::KIND_FIELD)
                ->orderBy('position')
                ->lockForUpdate()
                ->get();

            $byUrl = $existing->filter(fn (ProfileField $field) => $field->url)->keyBy('url');
            $same = $existing->count() === count($fields) && $existing->values()->every(
                fn (ProfileField $field, int $i) => $field->name === $fields[$i]['name']
                    && $field->value === $fields[$i]['value']
                    && $field->url === $fields[$i]['url']
            );

            if ($same) {
                $check = $existing->contains(fn (ProfileField $field) => $field->url && ($field->checked_at === null || $field->checked_at->lt($stale)));

                return false;
            }

            ProfileField::query()->where('profile_id', $pid)->where('kind', ProfileField::KIND_FIELD)->delete();

            foreach ($fields as $position => $field) {
                $previous = $field['url'] ? $byUrl->get($field['url']) : null;

                ProfileField::query()->create([
                    'profile_id' => $pid,
                    'kind' => ProfileField::KIND_FIELD,
                    'position' => $position,
                    'name' => $field['name'],
                    'value' => $field['value'],
                    'url' => $field['url'],
                    'verified_at' => $previous?->verified_at,
                    'checked_at' => $previous?->checked_at,
                    'check_error' => $previous?->check_error,
                ]);

                if ($field['url'] && (! $previous || $previous->checked_at === null || $previous->checked_at->lt($stale))) {
                    $check = true;
                }
            }

            return true;
        });

        if ($changed) {
            self::forget($pid);
        }

        if ($check) {
            VerifyProfileLinks::dispatch($pid, $targets, $stale->getTimestamp())->onQueue($queue);
        }

        return $changed;
    }

    protected static function firstHref(string $html): ?string
    {
        if ($html === '' || stripos($html, 'href') === false) {
            return null;
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $doc->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        } catch (Throwable) {
            return null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $node = (new DOMXPath($doc))->query('//a[@href]')?->item(0);

        return $node instanceof DOMElement ? trim($node->getAttribute('href')) : null;
    }
}
