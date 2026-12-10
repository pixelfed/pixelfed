<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\Status;
use App\Services\InstanceService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Cache;

class GroupMentionService
{
    public const string PATTERN = '/(?<![\p{L}\p{N}_!@\/.&#])!([a-z0-9_][a-z0-9_.-]{0,63})(?:@([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,63}))?/iu';

    public const string LOCAL = '/^[a-z0-9_]{3,30}$/';

    public const string CACHE = 'pf:group-mention:';

    public const int MAX = 10;

    /**
     * @return list<array{text: string, name: string, host: string|null, start: int, end: int}>
     */
    public static function extract(?string $text): array
    {
        if (! $text || ! str_contains($text, '!')) {
            return [];
        }

        if (! preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $found = [];

        foreach ($matches as $match) {
            $mention = self::normalize($match[1][0], isset($match[2]) && $match[2][1] >= 0 ? $match[2][0] : null);

            if ($mention === null) {
                continue;
            }

            $start = mb_strlen(substr($text, 0, $match[0][1]));

            $found[] = $mention + [
                'start' => $start,
                'end' => $start + mb_strlen($mention['text']),
            ];

            if (count($found) === self::MAX) {
                break;
            }
        }

        return $found;
    }

    /**
     * @return array{text: string, name: string, host: string|null}|null
     */
    public static function normalize(string $name, ?string $host = null): ?array
    {
        $host = $host === '' ? null : $host;
        $name = $host !== null ? $name : rtrim($name, '.-');
        $text = '!'.$name.($host !== null ? '@'.$host : '');
        $host = $host !== null ? strtolower($host) : null;

        if ($host !== null && Helpers::isLocalDomain($host)) {
            $host = null;
        }

        if ($host === null && ! preg_match(self::LOCAL, strtolower($name))) {
            return null;
        }

        return ['text' => $text, 'name' => strtolower($name), 'host' => $host];
    }

    /**
     * @return list<array{group: Group, text: string}>
     */
    public static function groups(?string $text): array
    {
        $out = [];

        foreach (self::extract($text) as $mention) {
            $group = self::find($mention['name'], $mention['host']);

            if ($group && ! isset($out[$mention['text']])) {
                $out[$mention['text']] = ['group' => $group, 'text' => $mention['text']];
            }
        }

        return array_values($out);
    }

    public static function hasUnknownRemote(?string $text): bool
    {
        if (! GroupFederationService::remote()) {
            return false;
        }

        foreach (self::extract($text) as $mention) {
            if ($mention['host'] && ! in_array($mention['host'], InstanceService::getBannedDomains(), true) && ! self::find($mention['name'], $mention['host'])) {
                return true;
            }
        }

        return false;
    }

    public static function find(string $name, ?string $host = null): ?Group
    {
        $acct = $host ? strtolower($name.'@'.$host) : strtolower($name);

        $id = Cache::remember(self::CACHE.$acct, 600, function () use ($name, $host) {
            $query = Group::query()->whereNull('status');

            $query = $host
                ? $query->where('local', false)->where('acct', strtolower($name.'@'.$host))
                : $query->where('local', true)->where('slug', strtolower($name));

            return $query->value('id') ?? 0;
        });

        if (! $id) {
            return null;
        }

        $group = Group::query()->whereNull('status')->find($id);

        if (! $group || ($host && in_array($host, InstanceService::getBannedDomains(), true))) {
            return null;
        }

        return $group;
    }

    public static function resolve(string $name, ?string $host = null): ?Group
    {
        $found = self::find($name, $host);

        if ($found || ! $host || ! GroupFederationService::remote()) {
            return $found;
        }

        if (in_array($host, InstanceService::getBannedDomains(), true)) {
            return null;
        }

        $group = GroupRemoteService::resolve('!'.$name.'@'.$host);
        Cache::forget(self::CACHE.strtolower($name.'@'.$host));

        return $group && $group->status === null ? $group : null;
    }

    public static function resolveText(?string $text): void
    {
        foreach (self::extract($text) as $mention) {
            if ($mention['host']) {
                self::resolve($mention['name'], $mention['host']);
            }
        }
    }

    public static function forget(Group $group): void
    {
        if ($group->local && $group->slug) {
            Cache::forget(self::CACHE.strtolower($group->slug));
        }

        if (! $group->local && $group->acct) {
            Cache::forget(self::CACHE.strtolower($group->acct));
        }
    }

    public static function href(Group $group, bool $federated = false): string
    {
        if ($federated && ! $group->local) {
            $metadata = is_array($group->metadata) ? $group->metadata : [];

            return is_string($metadata['url'] ?? null) ? $metadata['url'] : (string) $group->remote_url;
        }

        return $group->url();
    }

    public static function label(string $text, Group $group, bool $federated = false): string
    {
        if ($federated && $group->local && ! str_contains($text, '@')) {
            return $text.'@'.config('pixelfed.domain.app');
        }

        return $text;
    }

    /**
     * @return list<Group>
     */
    public static function tagged(Status $status): array
    {
        if (! $status->local || ! in_array($status->scope, ['public', 'unlisted'], true) || ! GroupFederationService::remote()) {
            return [];
        }

        $groups = [];

        foreach (self::extract($status->caption) as $mention) {
            $group = $mention['host'] ? self::find($mention['name'], $mention['host']) : null;

            if ($group && ! $group->local && $group->remote_url && ! isset($groups[$group->id])) {
                $groups[$group->id] = $group;
            }
        }

        return array_values($groups);
    }

    /**
     * @return list<array{type: string, href: string, name: string}>
     */
    public static function tags(Status $status): array
    {
        return array_map(fn (Group $group) => [
            'type' => 'Mention',
            'href' => (string) $group->remote_url,
            'name' => '!'.$group->acct,
        ], self::tagged($status));
    }

    /**
     * @return list<string>
     */
    public static function audience(Status $status): array
    {
        return array_map(fn (Group $group) => (string) $group->remote_url, self::tagged($status));
    }

    /**
     * @return list<string>
     */
    public static function inboxes(Status $status): array
    {
        return array_values(array_filter(array_map(function (Group $group) {
            $metadata = is_array($group->metadata) ? $group->metadata : [];

            return is_string($metadata['shared_inbox'] ?? null) ? $metadata['shared_inbox'] : $group->inbox_url;
        }, self::tagged($status))));
    }
}
