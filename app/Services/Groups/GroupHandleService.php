<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Profile;
use App\Models\User;
use App\Util\Lexer\RestrictedNames;
use Illuminate\Support\Str;

class GroupHandleService
{
    const PATTERN = '/^[a-z0-9_]{3,30}$/';

    const MIN = 3;

    const MAX = 30;

    public static function normalize(?string $value): string
    {
        $value = strtolower(trim((string) $value));

        return ltrim($value, '!@');
    }

    public static function valid(string $slug): bool
    {
        return (bool) preg_match(self::PATTERN, $slug);
    }

    public static function problem(string $slug, ?int $ignoreGroupId = null): ?string
    {
        if (! self::valid($slug)) {
            return 'Use 3 to 30 lowercase letters, numbers or underscores.';
        }

        if (! self::available($slug, $ignoreGroupId)) {
            return 'That handle is taken.';
        }

        return null;
    }

    public static function available(string $slug, ?int $ignoreGroupId = null): bool
    {
        if (in_array($slug, array_map('strtolower', RestrictedNames::get()), true)) {
            return false;
        }

        if (Group::withTrashed()->where('slug', $slug)->when($ignoreGroupId, fn ($q) => $q->whereKeyNot($ignoreGroupId))->exists()) {
            return false;
        }

        if (User::withTrashed()->where('username', $slug)->exists()) {
            return false;
        }

        return ! Profile::withTrashed()->whereNull('domain')->where('username', $slug)->exists();
    }

    public static function fromName(?string $name, ?int $ignoreGroupId = null): string
    {
        $base = Str::of(Str::ascii((string) $name))
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_')
            ->substr(0, self::MAX - 4)
            ->trim('_')
            ->toString();

        if (strlen($base) < self::MIN) {
            $base = $base === '' ? 'group' : $base.'_group';
        }

        if (self::available($base, $ignoreGroupId)) {
            return $base;
        }

        for ($i = 2; $i < 100; $i++) {
            $candidate = $base.'_'.$i;

            if (self::available($candidate, $ignoreGroupId)) {
                return $candidate;
            }
        }

        do {
            $candidate = $base.'_'.strtolower(Str::random(3));
        } while (! self::available($candidate, $ignoreGroupId));

        return $candidate;
    }

    public static function ensure(Group $group): string
    {
        if ($group->slug) {
            return $group->slug;
        }

        $slug = self::fromName($group->name, (int) $group->id);
        $group->slug = $slug;
        $group->saveQuietly();

        return $slug;
    }

    public static function locked(Group $group): bool
    {
        return GroupMember::whereGroupId($group->id)->whereLocalProfile(false)->exists();
    }

    public static function acct(Group $group): ?string
    {
        return $group->slug ? $group->slug.'@'.config('pixelfed.domain.app') : null;
    }
}
