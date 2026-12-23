<?php

namespace App\Services\Federation;

use App\Federation\Validators\ReplyRequestValidator;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Models\Circle;
use App\Models\CircleProfile;
use App\Models\Profile;
use App\Services\ActivityPubFanoutService;
use App\Services\ActivityPubFetchService;
use App\Services\CircleService;
use App\Services\NotificationService;
use App\Util\ActivityPub\Helpers;
use Closure;
use Illuminate\Support\Facades\Cache;

class CircleFederationService
{
    public const COLLECTION_TYPES = ['Collection', 'OrderedCollection'];

    public const REFRESH_EVERY = 600;

    public static function collection(Circle $circle): array
    {
        $members = Profile::query()
            ->whereIn('id', CircleService::memberIds($circle->id))
            ->get()
            ->map(fn (Profile $profile) => $profile->permalink())
            ->values()
            ->all();

        return [
            '@context' => GatedFederationService::AS_CONTEXT,
            'id' => $circle->collectionUrl(),
            'type' => 'Collection',
            'attributedTo' => $circle->owner?->permalink(),
            'name' => (string) $circle->name,
            'totalItems' => count($members),
            'items' => $members,
        ];
    }

    public static function servesTo(int|string|null $circleId, ?int $ownerId, Profile $signer): bool
    {
        if ($ownerId !== null && (int) $signer->id === $ownerId) {
            return true;
        }

        $members = CircleService::memberIds($circleId);

        if (in_array((int) $signer->id, $members, true)) {
            return true;
        }

        $domain = strtolower((string) $signer->domain);

        if ($domain === '') {
            return false;
        }

        if ($ownerId !== null && strtolower((string) Profile::query()->whereKey($ownerId)->value('domain')) === $domain) {
            return true;
        }

        return $members !== [] && Profile::query()->whereIn('id', $members)->where('domain', $domain)->exists();
    }

    public static function sendAdd(Circle $circle, Profile $member): void
    {
        self::sendMembership('Add', $circle, $member);
    }

    public static function sendRemove(Circle $circle, Profile $member): void
    {
        self::sendMembership('Remove', $circle, $member);
    }

    public static function sendLeave(Circle $circle, Profile $member): void
    {
        $owner = $circle->owner;

        if (! GatedFederationService::enabled() || $circle->isLocal() || ! $owner || $owner->domain === null || $member->domain !== null) {
            return;
        }

        DeliverGatedActivity::dispatch((int) $member->id, (int) $owner->id, [
            '@context' => GatedFederationService::AS_CONTEXT,
            'id' => $member->permalink('#circles/leave/'.hash('xxh3', (string) $circle->remote_url).'/'.now()->getTimestampMs()),
            'type' => 'Leave',
            'actor' => $member->permalink(),
            'to' => [$owner->remote_url],
            'object' => $circle->remote_url,
        ])->onQueue('high');
    }

    public static function sendUpdate(Circle $circle): void
    {
        $collection = self::collection($circle);
        unset($collection['@context'], $collection['items'], $collection['totalItems']);

        self::toMembers($circle, [
            '@context' => GatedFederationService::AS_CONTEXT,
            'id' => $circle->collectionUrl().'#updates/'.now()->getTimestampMs(),
            'type' => 'Update',
            'actor' => $circle->owner?->permalink(),
            'object' => $collection,
        ]);
    }

    public static function sendDelete(Circle $circle): void
    {
        self::toMembers($circle, [
            '@context' => GatedFederationService::AS_CONTEXT,
            'id' => $circle->collectionUrl().'#delete',
            'type' => 'Delete',
            'actor' => $circle->owner?->permalink(),
            'object' => $circle->collectionUrl(),
        ]);
    }

    public static function process(array $payload, Closure $signer): bool
    {
        if (! GatedFederationService::enabled()) {
            return false;
        }

        return match ($payload['type'] ?? null) {
            'Add' => self::joined($payload, $signer),
            'Remove' => self::removed($payload, $signer),
            'Leave' => self::left($payload, $signer),
            'Update' => self::renamed($payload, $signer),
            'Delete' => self::deleted($payload, $signer),
            default => false,
        };
    }

    public static function knownRemote(mixed $url): ?Circle
    {
        $url = ReplyRequestValidator::url($url);

        return $url ? Circle::query()->where('remote_url', $url)->first() : null;
    }

    public static function remoteCircle(string $url, Profile $owner, bool $discover): ?Circle
    {
        $circle = Circle::query()->where('remote_url', $url)->first();

        if ($circle) {
            return (int) $circle->profile_id === (int) $owner->id ? $circle : null;
        }

        return $discover ? self::discover($url, $owner) : null;
    }

    public static function refresh(Circle $circle): ?Circle
    {
        $owner = $circle->owner;

        if ($circle->isLocal() || ! $owner || ! $circle->remote_url) {
            return null;
        }

        if ($circle->fetched_at && $circle->fetched_at->gt(now()->subSeconds(self::REFRESH_EVERY))) {
            return $circle;
        }

        return self::discover($circle->remote_url, $owner);
    }

    public static function localCircle(mixed $url): ?Circle
    {
        $url = ReplyRequestValidator::url($url);
        $path = $url ? (string) parse_url($url, PHP_URL_PATH) : '';

        if (! $url || ! Helpers::isLocalDomain(ReplyRequestValidator::host($url)) || ! preg_match('#^/users/([^/]+)/circles/(\d+)$#', $path, $match)) {
            return null;
        }

        $circle = Circle::query()->whereNull('remote_url')->find((int) $match[2]);

        return $circle && strcasecmp((string) $circle->owner?->username, rawurldecode($match[1])) === 0 ? $circle : null;
    }

    private static function joined(array $payload, Closure $signer): bool
    {
        $member = self::localActor($payload['object'] ?? null);
        $target = ReplyRequestValidator::url($payload['target'] ?? null);

        if (! $member || ! $target) {
            return false;
        }

        $owner = self::sender($payload, $signer());

        if (! $owner || ReplyRequestValidator::host($target) !== ReplyRequestValidator::host((string) $owner->remote_url)) {
            return true;
        }

        $circle = self::discover($target, $owner);

        if ($circle && CircleService::isMember($circle->id, $member->id)) {
            NotificationService::firstOrCreateNotification($member->id, $owner->id, CircleService::ADDED_ACTION, $circle->id, Circle::class);
        }

        return true;
    }

    private static function removed(array $payload, Closure $signer): bool
    {
        $member = self::localActor($payload['object'] ?? null);
        $circle = $member ? self::knownRemote($payload['target'] ?? null) : null;

        if (! $circle) {
            return false;
        }

        $owner = self::sender($payload, $signer());

        if ($owner && (int) $circle->profile_id === (int) $owner->id) {
            CircleService::removeMember($circle, $member);
        }

        return true;
    }

    private static function left(array $payload, Closure $signer): bool
    {
        $object = $payload['object'] ?? null;
        $circle = self::localCircle(is_array($object) ? ($object['id'] ?? null) : $object);

        if (! $circle) {
            return false;
        }

        $member = self::sender($payload, $signer());

        if ($member) {
            CircleService::leave($circle, $member);
        }

        return true;
    }

    private static function renamed(array $payload, Closure $signer): bool
    {
        $object = $payload['object'] ?? null;

        if (! is_array($object) || ! in_array($object['type'] ?? null, self::COLLECTION_TYPES, true)) {
            return false;
        }

        $circle = self::knownRemote($object['id'] ?? null);

        if (! $circle) {
            return false;
        }

        $owner = self::sender($payload, $signer());

        if ($owner && (int) $circle->profile_id === (int) $owner->id && ($object['attributedTo'] ?? null) === $owner->remote_url) {
            $circle->name = self::name($object['name'] ?? null);
            $circle->save();
        }

        return true;
    }

    private static function deleted(array $payload, Closure $signer): bool
    {
        $object = $payload['object'] ?? null;
        $circle = self::knownRemote(is_array($object) ? ($object['id'] ?? null) : $object);

        if (! $circle) {
            return false;
        }

        $owner = self::sender($payload, $signer());

        if ($owner && (int) $circle->profile_id === (int) $owner->id) {
            CircleService::purge($circle);
        }

        return true;
    }

    private static function discover(string $url, Profile $owner): ?Circle
    {
        $existing = Circle::query()->where('remote_url', $url)->first();

        if ($existing && (int) $existing->profile_id !== (int) $owner->id) {
            return null;
        }

        $lock = 'pf:circles:discover:'.hash('sha256', $url);

        if (! Cache::add($lock, 1, 30)) {
            return $existing;
        }

        $body = ActivityPubFetchService::get($url);
        $collection = is_string($body) ? json_decode($body, true) : null;

        if (
            ! is_array($collection)
            || ($collection['id'] ?? null) !== $url
            || ($collection['attributedTo'] ?? null) !== $owner->remote_url
            || ! in_array($collection['type'] ?? null, self::COLLECTION_TYPES, true)
        ) {
            return $existing;
        }

        $members = [];

        foreach (array_slice((array) ($collection['orderedItems'] ?? $collection['items'] ?? []), 0, Circle::MAX_MEMBERS) as $item) {
            $actor = ReplyRequestValidator::url(is_array($item) ? ($item['id'] ?? null) : $item);
            $profile = $actor ? (self::localActor($actor) ?? (Helpers::isLocalDomain(ReplyRequestValidator::host($actor)) ? null : Helpers::profileFetch($actor))) : null;

            if (
                $profile
                && $profile->status === null
                && (int) $profile->id !== (int) $owner->id
                && ! ($profile->domain === null && CircleService::blockedBetween((int) $owner->id, (int) $profile->id))
            ) {
                $members[(int) $profile->id] = $profile;
            }
        }

        $local = array_filter($members, fn (Profile $profile) => $profile->domain === null);

        if ($local === [] && ! $existing) {
            return null;
        }

        $circle = $existing ?? new Circle;
        $circle->forceFill([
            'profile_id' => $owner->id,
            'remote_url' => $url,
            'name' => self::name($collection['name'] ?? null),
            'scope' => 'private',
            'active' => true,
            'fetched_at' => now(),
        ])->save();

        CircleProfile::query()
            ->where('circle_id', $circle->id)
            ->whereNotIn('profile_id', array_keys($members) ?: [0])
            ->get()
            ->each->delete();

        foreach ($members as $profile) {
            CircleProfile::query()->firstOrCreate(
                ['circle_id' => $circle->id, 'profile_id' => $profile->id],
                ['owner_id' => $owner->id]
            );
        }

        CircleService::recount($circle);

        return $circle->fresh();
    }

    private static function sendMembership(string $type, Circle $circle, Profile $member): void
    {
        $owner = $circle->owner;

        if (! GatedFederationService::enabled() || ! $circle->isLocal() || ! $owner || $member->domain === null) {
            return;
        }

        DeliverGatedActivity::dispatch((int) $owner->id, (int) $member->id, [
            '@context' => GatedFederationService::AS_CONTEXT,
            'id' => $owner->permalink('#circles/'.$circle->id.'/'.strtolower($type).'/'.$member->id.'/'.now()->getTimestampMs()),
            'type' => $type,
            'actor' => $owner->permalink(),
            'to' => [$member->remote_url],
            'object' => $member->remote_url,
            'target' => $circle->collectionUrl(),
        ])->onQueue('high');
    }

    private static function toMembers(Circle $circle, array $activity): void
    {
        $owner = $circle->owner;

        if (! GatedFederationService::enabled() || ! $circle->isLocal() || ! $owner) {
            return;
        }

        $inboxes = Profile::query()
            ->whereIn('id', CircleService::memberIds($circle->id))
            ->whereNotNull('domain')
            ->get()
            ->map(fn (Profile $profile) => GatedFederationService::inbox($profile))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($inboxes !== []) {
            ActivityPubFanoutService::dispatch($owner, $activity, $inboxes);
        }
    }

    private static function sender(array $payload, mixed $signer): ?Profile
    {
        if (! $signer instanceof Profile || $signer->domain === null || $signer->status !== null) {
            return null;
        }

        return ($payload['actor'] ?? null) === $signer->remote_url ? $signer : null;
    }

    private static function localActor(mixed $url): ?Profile
    {
        $url = ReplyRequestValidator::url($url);
        $path = $url ? (string) parse_url($url, PHP_URL_PATH) : '';

        if (! $url || ! Helpers::isLocalDomain(ReplyRequestValidator::host($url)) || ! preg_match('#^/users/([^/]+)$#', $path, $match)) {
            return null;
        }

        return Profile::query()
            ->whereNull('domain')
            ->whereNull('status')
            ->where('username', rawurldecode($match[1]))
            ->first();
    }

    private static function name(mixed $name): string
    {
        $name = is_string($name) ? trim(strip_tags($name)) : '';

        return mb_substr($name !== '' ? $name : 'Circle', 0, CircleService::NAME_MAX);
    }
}
