<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\GroupMember;
use App\Services\AccountService;

class GroupStaffService
{
    const LIMIT = 50;

    const ORDER = ['founder' => 0, 'admin' => 1, 'moderator' => 2];

    /**
     * @return list<array{account: array<string, mixed>, role: string}>
     */
    public static function get(Group $group): array
    {
        if (GroupRemoteService::isRemote($group)) {
            $metadata = is_array($group->metadata) ? $group->metadata : [];
            $ids = array_slice(array_values(array_filter((array) ($metadata['moderator_ids'] ?? []), 'is_numeric')), 0, self::LIMIT);

            return self::accounts(array_map(fn ($id) => ['id' => (int) $id, 'role' => 'moderator'], $ids));
        }

        $members = GroupMember::query()
            ->where('group_id', $group->id)
            ->where('join_request', false)
            ->whereIn('role', GroupApiService::MODERATOR_ROLES)
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get(['id', 'profile_id', 'role'])
            ->sortBy(fn (GroupMember $member) => [self::ORDER[$member->role] ?? 3, $member->id])
            ->values();

        return self::accounts($members->map(fn (GroupMember $member) => ['id' => (int) $member->profile_id, 'role' => (string) $member->role])->all());
    }

    /**
     * @param  array<int, array{id: int, role: string}>  $people
     * @return list<array{account: array<string, mixed>, role: string}>
     */
    protected static function accounts(array $people): array
    {
        $staff = [];

        foreach ($people as $person) {
            $account = AccountService::get($person['id'], true);

            if (is_array($account)) {
                $staff[] = ['account' => $account, 'role' => $person['role']];
            }
        }

        return $staff;
    }
}
