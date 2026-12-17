<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\Profile;
use App\Services\GroupService;

class GroupDraftPreviewService
{
    public const MAX_NOTIFIED = 20;

    public static function preview(Group $group, int $authorId, string $text): array
    {
        $text = str_replace("\r\n", "\n", $text);
        $render = GroupRichTextService::render($group, $text);

        $issues = [
            ...GroupDraftCheckService::issues($text, $render['html']),
            ...self::mentionIssues($text, $render),
        ];

        usort($issues, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return [
            'content_html' => $render['html'],
            'issues' => array_map(fn (array $issue) => $issue + [
                'level' => $issue['kind'] === 'remote_group' ? 'info' : 'warning',
            ], array_slice($issues, 0, GroupDraftCheckService::MAX_ISSUES)),
            'notified' => self::notified($group, $authorId, $render['mentions']),
            'tags' => array_values($render['tags']),
        ];
    }

    protected static function mentionIssues(string $text, array $render): array
    {
        $local = strtolower((string) config('pixelfed.domain.app'));
        $users = [];
        $groups = [];

        foreach ($render['mentions'] as $profile) {
            $users[strtolower(ltrim((string) $profile->username, '@'))] = true;
        }

        foreach ($render['groups'] as $found) {
            $groups[(int) $found->id] = true;
        }

        $issues = [];
        $seen = [];

        foreach (GroupDraftCheckService::mentions($text) as $mention) {
            $key = $mention['kind'].':'.strtolower($mention['text']);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $remote = $mention['host'] !== null && $mention['host'] !== $local;

            if ($mention['kind'] === 'user') {
                $acct = strtolower($mention['name'].($remote ? '@'.$mention['host'] : ''));

                if (! isset($users[$acct])) {
                    $issues[] = self::issue($remote ? 'remote_mention' : 'mention', $mention);
                }

                continue;
            }

            $normal = GroupMentionService::normalize($mention['name'], $mention['host']);

            if ($normal === null) {
                continue;
            }

            $found = GroupMentionService::find($normal['name'], $normal['host']);

            if ($found && isset($groups[(int) $found->id])) {
                continue;
            }

            $pending = $normal['host'] !== null && GroupFederationService::remote();
            $issues[] = self::issue($pending ? 'remote_group' : 'group', $mention);
        }

        return $issues;
    }

    protected static function issue(string $kind, array $mention): array
    {
        return [
            'kind' => $kind,
            'marker' => null,
            'text' => $mention['text'],
            'start' => $mention['start'],
            'end' => $mention['end'],
            'fix' => null,
        ];
    }

    protected static function notified(Group $group, int $authorId, array $mentions): array
    {
        $out = [];

        foreach ($mentions as $profile) {
            if (! $profile instanceof Profile || $profile->domain !== null || $profile->status !== null || (int) $profile->id === $authorId) {
                continue;
            }

            if ($group->is_private && ! GroupService::isMember($group->id, $profile->id)) {
                continue;
            }

            $out[(int) $profile->id] = [
                'id' => (string) $profile->id,
                'username' => (string) $profile->username,
                'acct' => (string) $profile->username,
            ];

            if (count($out) === self::MAX_NOTIFIED) {
                break;
            }
        }

        return array_values($out);
    }
}
