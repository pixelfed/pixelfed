<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Profile;
use App\Services\InstanceService;

class GroupDialectService
{
    const THREAD = 'thread';

    const MICROBLOG = 'microblog';

    const WALL = 'wall';

    const BOOST = 'boost';

    const MICROBLOG_SOFTWARE = [
        'mastodon', 'gotosocial', 'misskey', 'sharkey', 'iceshrimp', 'iceshrimp.net', 'firefish',
        'foundkey', 'catodon', 'cherrypick', 'akkoma', 'pleroma', 'takahe', 'snac', 'mitra', 'hollo',
    ];

    const WALL_SOFTWARE = ['smithereen'];

    const BOOST_SOFTWARE = ['friendica', 'hubzilla', 'streams', 'forte', 'guppe'];

    public static function ofSoftware(?string $software): string
    {
        $software = strtolower(trim((string) $software));

        return match (true) {
            in_array($software, self::MICROBLOG_SOFTWARE, true) => self::MICROBLOG,
            in_array($software, self::WALL_SOFTWARE, true) => self::WALL,
            in_array($software, self::BOOST_SOFTWARE, true) => self::BOOST,
            default => self::THREAD,
        };
    }

    public static function ofDomain(?string $domain): string
    {
        $domain = strtolower(trim((string) $domain));

        if ($domain === '') {
            return self::THREAD;
        }

        $software = InstanceService::software($domain);

        return self::ofSoftware(is_string($software) && $software !== '' ? $software : GroupPrivacyService::cachedSoftware($domain));
    }

    public static function style(Group $group): string
    {
        if ($group->local) {
            return self::THREAD;
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $style = $metadata['style'] ?? null;

        return in_array($style, [self::WALL, self::BOOST], true) ? $style : self::THREAD;
    }

    public static function titled(Group $group): bool
    {
        return self::style($group) === self::THREAD;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function detect(?string $software, array $metadata): string
    {
        $style = self::ofSoftware($software);

        if ($style === self::WALL || $style === self::BOOST) {
            return $style;
        }

        if (($software === null || $software === '') && isset($metadata['wall']) && ! isset($metadata['moderators'])) {
            return self::WALL;
        }

        return self::THREAD;
    }

    /**
     * @return array{microblog: array<int, string>, wall: array<int, string>}
     */
    public static function memberInboxes(Group $group, bool $private = false): array
    {
        $out = [self::MICROBLOG => [], self::WALL => []];
        $ids = GroupMember::query()
            ->where('group_id', $group->id)
            ->where('local_profile', false)
            ->where('join_request', false)
            ->pluck('profile_id');

        if ($ids->isEmpty()) {
            return $out;
        }

        $dialects = [];

        foreach (Profile::query()->whereIn('id', $ids->all())->whereNotNull('domain')->whereNull('status')->get(['id', 'domain', 'sharedInbox', 'inbox_url']) as $profile) {
            $domain = strtolower((string) $profile->domain);
            $inbox = $profile->sharedInbox ?: $profile->inbox_url;

            if ($domain === '' || ! is_string($inbox) || $inbox === '' || GroupFederationService::blocksDomain($group, $domain)) {
                continue;
            }

            $dialects[$domain] ??= $private && ! GroupPrivacyService::keepsPrivate($domain) ? self::THREAD : self::ofDomain($domain);

            if (isset($out[$dialects[$domain]]) && ! in_array($inbox, $out[$dialects[$domain]], true)) {
                $out[$dialects[$domain]][] = $inbox;
            }
        }

        return $out;
    }
}
