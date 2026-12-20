<?php

namespace App\Services;

use App\Exceptions\StarterKitException;
use App\Models\FeatureAuthorization;
use App\Models\Profile;
use App\Models\RemoteStarterKitItem;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\Status;
use App\Models\User;
use App\Services\Admin\StaffService;
use App\Services\Media\FocalPoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StarterKitService
{
    public const int NAME_LIMIT = 40;

    public const int DESCRIPTION_LIMIT = 100;

    public const int ITEMS_CEILING = 150;

    public const int ESTABLISHED_DAYS = 7;

    public const array CREATE_MODES = ['everyone', 'established', 'staff', 'nobody'];

    public const array UPDATABLE = ['name', 'description', 'language', 'sensitive', 'discoverable', 'topic'];

    private const string PREVIEW_KEY = 'pf:services:starter-kits:previews:';

    public static function maxItems(): int
    {
        return max(1, min(self::ITEMS_CEILING, (int) (config_cache('pixelfed.starter_kits.max_items') ?: 25)));
    }

    public static function maxPerAccount(): int
    {
        return max(1, (int) (config_cache('pixelfed.starter_kits.max_per_account') ?: 10));
    }

    public static function enabled(): bool
    {
        $value = config_cache('pixelfed.starter_kits.enabled');

        return $value === null || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function createMode(): string
    {
        $mode = (string) config_cache('pixelfed.starter_kits.create_mode');

        return in_array($mode, self::CREATE_MODES, true) ? $mode : 'everyone';
    }

    public static function createBlock(?User $user): ?string
    {
        if (! self::enabled()) {
            return 'Starter kits are turned off on this server.';
        }

        if (! $user) {
            return 'You cannot make starter kits.';
        }

        $staff = (bool) $user->is_admin || StaffService::isStaff($user);

        return match (self::createMode()) {
            'nobody' => 'Starter kits cannot be made on this server right now.',
            'staff' => $staff ? null : 'Only staff can make starter kits on this server.',
            'established' => $staff || ($user->created_at && $user->created_at->lte(now()->subDays(self::ESTABLISHED_DAYS)))
                ? null
                : 'You can make starter kits once your account is '.self::ESTABLISHED_DAYS.' days old.',
            default => null,
        };
    }

    public static function staffViewer(?int $profileId): bool
    {
        if (! $profileId) {
            return false;
        }

        $user = User::query()->where('profile_id', $profileId)->first();

        return $user instanceof User && ! $user->status && StaffService::can($user, 'kits');
    }

    /**
     * @return array{hidden_by_staff: bool, sensitive_by_staff: bool}
     */
    public static function staffState(StarterKit $kit): array
    {
        return [
            'hidden_by_staff' => $kit->hidden_at !== null,
            'sensitive_by_staff' => (bool) $kit->staff_sensitive,
        ];
    }

    public static function find(mixed $id): ?StarterKit
    {
        if (! is_numeric($id) || ! self::enabled()) {
            return null;
        }

        $kit = StarterKit::query()->with('profile')->find((int) $id);

        return $kit && StarterKitFederationService::owner($kit) ? $kit : null;
    }

    public static function findAny(mixed $id): ?StarterKit
    {
        if (! is_numeric($id) || ! self::enabled()) {
            return null;
        }

        $kit = StarterKit::query()->with('profile')->find((int) $id);

        if (! $kit) {
            return null;
        }

        if ($kit->isRemote()) {
            return RemoteStarterKitService::available($kit) ? $kit : null;
        }

        return StarterKitFederationService::owner($kit) ? $kit : null;
    }

    public static function canView(StarterKit $kit, ?int $viewerId): bool
    {
        if ($kit->isRemote()) {
            return RemoteStarterKitService::canView($kit, $viewerId);
        }

        $owner = StarterKitFederationService::owner($kit);

        if (! $owner) {
            return false;
        }

        if ($viewerId === (int) $owner->id) {
            return true;
        }

        if ($kit->hidden_at) {
            return self::staffViewer($viewerId);
        }

        if (! $viewerId) {
            return ! SensitiveProfileService::has($owner->id);
        }

        return ! CollectionService::blocks((int) $owner->id, $viewerId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function attributes(array $input, bool $creating): array
    {
        $out = [];

        if (array_key_exists('name', $input) || $creating) {
            $name = CollectionService::cleanTitle(strip_tags((string) ($input['name'] ?? '')), self::NAME_LIMIT);

            if ($name === '') {
                throw new StarterKitException('Name can\'t be blank.', 422);
            }

            $out['name'] = $name;
        }

        if (array_key_exists('description', $input)) {
            $out['description'] = CollectionService::cleanDescription(strip_tags((string) $input['description']), self::DESCRIPTION_LIMIT);
        }

        if (array_key_exists('language', $input)) {
            $language = $input['language'] === null ? '' : strtolower(trim((string) $input['language']));

            if ($language !== '' && ! preg_match('/^[a-z]{2,3}$/', $language)) {
                throw new StarterKitException('Language must be an ISO 639 code.', 422);
            }

            $out['language'] = $language === '' ? null : $language;
        }

        if (array_key_exists('tag_name', $input)) {
            $out['topic'] = self::topic($input['tag_name']);
        }

        foreach (['sensitive', 'discoverable'] as $key) {
            if (array_key_exists($key, $input)) {
                $out[$key] = filter_var($input[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if (array_key_exists('layout', $input)) {
            if (! in_array($input['layout'], StarterKit::LAYOUTS, true)) {
                throw new StarterKitException('Layout must be one of '.implode(', ', StarterKit::LAYOUTS).'.', 422);
            }

            $out['layout'] = $input['layout'];
        }

        return $out;
    }

    public static function topic(mixed $value): ?string
    {
        $topic = ltrim(trim((string) ($value ?? '')), '#');

        if ($topic === '') {
            return null;
        }

        if (mb_strlen($topic) > 100 || ! preg_match('/^[\p{L}\p{N}_]+$/u', $topic)) {
            throw new StarterKitException('The topic must be a single hashtag.', 422);
        }

        return $topic;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<int|string>  $accountIds
     */
    public static function create(Profile $owner, array $input, array $accountIds = []): StarterKit
    {
        $blocked = self::createBlock($owner->user);

        if ($blocked !== null) {
            throw new StarterKitException($blocked, 403);
        }

        if (StarterKit::query()->where('profile_id', $owner->id)->count() >= self::maxPerAccount()) {
            throw new StarterKitException('You can have up to '.self::maxPerAccount().' starter kits.', 422);
        }

        $attributes = self::attributes($input, true);
        $targets = self::targets($owner, $accountIds);

        $kit = DB::transaction(function () use ($owner, $attributes, $targets) {
            $kit = new StarterKit;
            $kit->id = SnowflakeService::next();
            $kit->profile_id = $owner->id;
            $kit->layout = StarterKit::LAYOUT_CARDS;
            $kit->discoverable = true;
            $kit->sensitive = false;
            $kit->fill($attributes);
            $kit->save();

            foreach ($targets as $i => $target) {
                self::newItem($kit, $target, $i + 1);
            }

            return $kit;
        });

        $kit->load('profile');
        $items = StarterKitItem::query()->with(['profile', 'kit'])->where('starter_kit_id', $kit->id)->orderBy('position')->get();

        foreach ($items as $item) {
            if ($item->profile && $item->profile->domain === null) {
                self::acceptLocal($kit, $item, $owner, false);
            }
        }

        StarterKitFederationService::kitAdded($kit);

        foreach ($items as $item) {
            if ($item->profile && $item->profile->domain !== null) {
                StarterKitFederationService::requestFeature($item);
            }
        }

        return $kit;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function update(StarterKit $kit, array $input): StarterKit
    {
        $kit->fill(self::attributes($input, false));

        if ($kit->staff_sensitive) {
            $kit->sensitive = true;
        }

        $changed = array_intersect(array_keys($kit->getDirty()), self::UPDATABLE) !== [];
        $renamed = $kit->isDirty('name');
        $kit->save();

        if ($renamed) {
            FeatureAuthorization::query()
                ->where('collection_url', StarterKitFederationService::id($kit))
                ->update(['collection_name' => $kit->name]);
        }

        if ($changed) {
            StarterKitFederationService::kitUpdated($kit);
        }

        return $kit;
    }

    public static function destroy(StarterKit $kit): void
    {
        if ($kit->isRemote()) {
            RemoteStarterKitService::purge($kit);

            return;
        }

        $inboxes = StarterKitFederationService::memberInboxes($kit);
        $items = StarterKitItem::query()->where('starter_kit_id', $kit->id)->get();

        StarterKitFederationService::kitRemoved($kit, $inboxes);
        StarterKitNotificationService::forget($items);

        DB::transaction(function () use ($kit) {
            FeatureAuthorization::query()->where('collection_url', StarterKitFederationService::id($kit))->delete();
            StarterKitItem::query()->where('starter_kit_id', $kit->id)->delete();
            DB::table('starter_kit_follows')->where('starter_kit_id', $kit->id)->delete();
            $kit->delete();
        });
    }

    public static function addAccount(StarterKit $kit, Profile $target): StarterKitItem
    {
        $owner = StarterKitFederationService::owner($kit);

        if (! $owner) {
            throw new StarterKitException('Record not found', 404);
        }

        $existing = StarterKitItem::query()->where('starter_kit_id', $kit->id)->where('profile_id', $target->id)->first();

        if ($existing) {
            if (in_array($existing->state, [StarterKitItem::STATE_PENDING, StarterKitItem::STATE_ACCEPTED], true)) {
                return $existing;
            }

            throw new StarterKitException('This account can\'t be added to starter kits.', 403);
        }

        if (self::activeCount($kit) >= self::maxItems()) {
            throw new StarterKitException('Starter kits can have up to '.self::maxItems().' accounts.', 422);
        }

        self::targets($owner, [$target->id]);

        $position = (int) StarterKitItem::query()->where('starter_kit_id', $kit->id)->max('position') + 1;
        $item = self::newItem($kit, $target, $position);
        $item->load(['profile', 'kit']);

        if ($target->domain === null) {
            self::acceptLocal($kit, $item, $owner, true);
        } else {
            StarterKitFederationService::requestFeature($item);
        }

        $kit->touch();

        return $item;
    }

    public static function removeItem(StarterKitItem $item): void
    {
        $kit = $item->kit;

        if (! $kit) {
            $item->delete();

            return;
        }

        if ($item->isAccepted()) {
            StarterKitFederationService::itemRemoved($item, $kit);
        }

        StarterKitNotificationService::forget([$item]);

        if ($item->feature_authorization_id) {
            FeatureAuthorization::query()->whereKey($item->feature_authorization_id)->delete();
        }

        $item->delete();
        $kit->touch();
    }

    public static function revokeByMember(StarterKitItem $item): void
    {
        if ($item->state === StarterKitItem::STATE_REVOKED) {
            return;
        }

        $auth = $item->feature_authorization_id ? FeatureAuthorization::query()->find($item->feature_authorization_id) : null;

        if ($auth && ! $auth->isRevoked()) {
            FeaturedCollectionService::revoke($auth);

            return;
        }

        self::markRevoked($item);
    }

    public static function stampRevoked(FeatureAuthorization $auth): bool
    {
        if (! str_starts_with($auth->collection_url, url('/kits/'))) {
            return false;
        }

        $item = StarterKitItem::query()->with(['kit', 'profile'])->where('feature_authorization_id', $auth->id)->first();

        if ($item) {
            self::markRevoked($item);
        }

        return true;
    }

    public static function answer(Profile $actor, mixed $request, bool $accepted, mixed $result = null): bool
    {
        $requestId = self::idOf($request);

        if (! is_string($requestId) || ! str_starts_with($requestId, url('/kits/'))) {
            return false;
        }

        $item = StarterKitItem::query()->with(['kit', 'profile'])->where('activity_uri', $requestId)->first();

        if (! $item || (int) $item->profile_id !== (int) $actor->id || ! $item->isPending() || ! $item->kit) {
            return true;
        }

        if (! $accepted) {
            $item->state = StarterKitItem::STATE_REJECTED;
            $item->save();

            return true;
        }

        $stamp = self::idOf($result);

        if (! is_string($stamp) || strlen($stamp) > 500 || ! CollectionService::httpsUrl($stamp) || ! FeaturedCollectionService::sameHost($stamp, (string) $actor->remote_url)) {
            return true;
        }

        $item->approval_uri = $stamp;
        $item->state = StarterKitItem::STATE_ACCEPTED;
        $item->save();
        $item->kit->touch();

        StarterKitFederationService::itemAdded($item);

        return true;
    }

    public static function remoteStampDeleted(Profile $actor, mixed $object): bool
    {
        $stamp = self::idOf($object);

        if (! is_string($stamp) || $stamp === '') {
            return false;
        }

        $items = StarterKitItem::query()->with(['kit', 'profile'])->where('approval_uri', $stamp)->get();

        if ($items->isEmpty()) {
            return false;
        }

        foreach ($items as $item) {
            if ((int) $item->profile_id === (int) $actor->id) {
                self::markRevoked($item);
            }
        }

        return true;
    }

    public static function isKnownStamp(mixed $object): bool
    {
        $stamp = self::idOf($object);

        return is_string($stamp) && $stamp !== '' && StarterKitItem::query()->where('approval_uri', $stamp)->exists();
    }

    public static function onBlock(int $blockerId, int $blockedId): void
    {
        StarterKitItem::query()
            ->with(['kit', 'profile'])
            ->where('profile_id', $blockedId)
            ->whereIn('starter_kit_id', StarterKit::query()->where('profile_id', $blockerId)->select('id'))
            ->get()
            ->each(fn (StarterKitItem $item) => self::removeItem($item));
    }

    public static function purgeProfile(int $profileId): void
    {
        StarterKitItem::query()
            ->with(['kit', 'profile'])
            ->where('profile_id', $profileId)
            ->get()
            ->each(fn (StarterKitItem $item) => self::removeItem($item));

        RemoteStarterKitItem::query()->where('profile_id', $profileId)->delete();

        StarterKit::query()->where('profile_id', $profileId)->whereNotNull('uri')->get()
            ->each(fn (StarterKit $kit) => RemoteStarterKitService::purge($kit));

        StarterKit::query()->where('profile_id', $profileId)->whereNull('uri')->get()->each(function (StarterKit $kit) {
            $items = StarterKitItem::query()->where('starter_kit_id', $kit->id)->get();
            StarterKitNotificationService::forget($items);
            FeatureAuthorization::query()->where('collection_url', StarterKitFederationService::id($kit))->delete();
            StarterKitItem::query()->where('starter_kit_id', $kit->id)->delete();
            DB::table('starter_kit_follows')->where('starter_kit_id', $kit->id)->delete();
            $kit->delete();
        });
    }

    /**
     * @return SupportCollection<int, StarterKitItem>
     */
    /**
     * @return array<string, mixed>
     */
    public static function summary(StarterKit $kit, ?int $viewerId): array
    {
        $items = self::visibleItems($kit, $viewerId);
        $faces = $items->take(5)->map(fn (StarterKitItem $item) => AccountService::get($item->profile_id, true))
            ->filter()
            ->map(fn (array $a) => ['id' => (string) $a['id'], 'acct' => $a['acct'] ?? null, 'avatar' => $a['avatar'] ?? null])
            ->values()
            ->all();
        $covers = [];

        foreach ($items as $item) {
            $preview = self::previews((int) $item->profile_id)[0] ?? null;

            if ($preview) {
                $covers[] = $preview;
            }

            if (count($covers) >= 3) {
                break;
            }
        }

        return [
            ...self::toMastodon($kit, $viewerId, $items),
            ...self::staffState($kit),
            ...self::remoteState($kit),
            'faces' => $faces,
            'covers' => $covers,
        ];
    }

    /**
     * @return array{remote: bool, domain: string|null, remote_url: string|null}
     */
    public static function remoteState(StarterKit $kit): array
    {
        return [
            'remote' => $kit->isRemote(),
            'domain' => $kit->isRemote() ? $kit->domain : null,
            'remote_url' => $kit->isRemote() ? ($kit->remote_url ?? $kit->uri) : null,
        ];
    }

    public static function visibleItems(StarterKit $kit, ?int $viewerId): SupportCollection
    {
        $owner = $viewerId !== null && $viewerId === (int) $kit->profile_id;
        $states = $owner ? [StarterKitItem::STATE_PENDING, StarterKitItem::STATE_ACCEPTED] : [StarterKitItem::STATE_ACCEPTED];

        return StarterKitItem::query()
            ->with('profile')
            ->where('starter_kit_id', $kit->id)
            ->whereIn('state', $states)
            ->orderBy('position')
            ->get()
            ->filter(fn (StarterKitItem $item) => $item->profile && $item->profile->status === null
                && ($viewerId ? ! CollectionService::blocks($viewerId, (int) $item->profile_id) : ! SensitiveProfileService::has($item->profile_id)))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public static function toMastodon(StarterKit $kit, ?int $viewerId, ?SupportCollection $items = null): array
    {
        $items ??= self::visibleItems($kit, $viewerId);

        return [
            'id' => (string) $kit->id,
            'uri' => $kit->uri ?? StarterKitFederationService::id($kit),
            'name' => $kit->name,
            'description' => $kit->description,
            'language' => $kit->language,
            'account_id' => (string) $kit->profile_id,
            'local' => ! $kit->isRemote(),
            'sensitive' => (bool) $kit->sensitive,
            'discoverable' => (bool) $kit->discoverable,
            'url' => $kit->url(),
            'item_count' => $items->count(),
            'created_at' => self::timestamp($kit->created_at),
            'updated_at' => self::timestamp($kit->updated_at ?? $kit->created_at),
            'tag' => $kit->topic ? ['name' => $kit->topic, 'url' => config('routes.hashtag.base').$kit->topic] : null,
            'items' => $items->map(fn (StarterKitItem $item) => self::itemToMastodon($item))->values()->all(),
            'layout' => $kit->layout,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function itemToMastodon(StarterKitItem $item): array
    {
        $res = [
            'id' => (string) $item->id,
            'state' => $item->stateName(),
            'created_at' => self::timestamp($item->created_at),
        ];

        if (in_array($item->state, [StarterKitItem::STATE_PENDING, StarterKitItem::STATE_ACCEPTED], true)) {
            $res['account_id'] = (string) $item->profile_id;
        }

        return $res;
    }

    /**
     * @return array{collection: array<string, mixed>, accounts: list<array<string, mixed>>}
     */
    public static function withAccounts(StarterKit $kit, ?int $viewerId): array
    {
        $items = self::visibleItems($kit, $viewerId);
        $accounts = array_values(array_filter([
            AccountService::getMastodon($kit->profile_id, true),
            ...$items->map(fn (StarterKitItem $item) => AccountService::getMastodon($item->profile_id, true))->all(),
        ]));

        return ['collection' => self::toMastodon($kit, $viewerId, $items), 'accounts' => $accounts];
    }

    /**
     * @return list<array{status_id: string, type: string|null, url: string|null, preview_url: string|null, blurhash: string|null, focus: array{x: float, y: float}|null, sensitive: bool}>
     */
    public static function previews(int $profileId, int $count = 3): array
    {
        return Cache::remember(self::PREVIEW_KEY.$profileId, 600, function () use ($profileId, $count) {
            $out = [];
            $ids = Status::query()
                ->where('profile_id', $profileId)
                ->whereIn('type', CollectionService::COLLECTIBLE_TYPES)
                ->where('scope', 'public')
                ->whereNull('reblog_of_id')
                ->whereNull('in_reply_to_id')
                ->orderByDesc('id')
                ->limit($count * 3)
                ->pluck('id');

            foreach ($ids as $id) {
                $status = StatusService::get($id, false);
                $media = is_array($status) ? ($status['media_attachments'][0] ?? null) : null;

                if (! is_array($media)) {
                    continue;
                }

                $out[] = [
                    'status_id' => (string) $status['id'],
                    'type' => $media['type'] ?? null,
                    'url' => $media['url'] ?? null,
                    'preview_url' => $media['preview_url'] ?? null,
                    'blurhash' => $media['blurhash'] ?? null,
                    'focus' => FocalPoint::fromPayload($media),
                    'sensitive' => ! empty($status['sensitive']),
                ];

                if (count($out) >= $count) {
                    break;
                }
            }

            return $out;
        });
    }

    public static function activeCount(StarterKit $kit): int
    {
        return StarterKitItem::query()
            ->where('starter_kit_id', $kit->id)
            ->whereIn('state', [StarterKitItem::STATE_PENDING, StarterKitItem::STATE_ACCEPTED])
            ->count();
    }

    public static function timestamp(?Carbon $date): ?string
    {
        return $date ? str_replace('+00:00', 'Z', $date->copy()->utc()->format(DATE_RFC3339_EXTENDED)) : null;
    }

    /**
     * @param  list<int|string>  $accountIds
     * @return list<Profile>
     */
    protected static function targets(Profile $owner, array $accountIds): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($accountIds, fn ($id) => is_numeric($id)))));

        if (count($ids) > self::maxItems()) {
            throw new StarterKitException('Starter kits can have up to '.self::maxItems().' accounts.', 422);
        }

        $profiles = Profile::query()->whereIn('id', $ids)->get()->keyBy('id');
        $refresher = app(RemoteActorRefresher::class);
        $targets = [];

        foreach ($ids as $id) {
            $target = $profiles->get($id);

            if (! $target) {
                throw new StarterKitException('Record not found', 404);
            }

            $target = $refresher->withFeaturePolicy($target);

            if (! StarterKitConsentService::addable(StarterKitConsentService::decision($owner, $target))) {
                throw new StarterKitException('This account can\'t be added to starter kits.', 403);
            }

            $targets[] = $target;
        }

        return $targets;
    }

    protected static function newItem(StarterKit $kit, Profile $target, int $position): StarterKitItem
    {
        $item = new StarterKitItem;
        $item->id = SnowflakeService::next();
        $item->starter_kit_id = $kit->id;
        $item->profile_id = $target->id;
        $item->position = $position;
        $item->state = StarterKitItem::STATE_PENDING;

        if ($target->domain !== null) {
            $item->activity_uri = StarterKitFederationService::id($kit).'#feature_requests/'.$item->id;
        }

        $item->save();

        return $item;
    }

    protected static function acceptLocal(StarterKit $kit, StarterKitItem $item, Profile $owner, bool $federate): void
    {
        $member = $item->profile;

        if (! $member) {
            return;
        }

        $auth = FeaturedCollectionService::authorize($member, $owner, StarterKitFederationService::id($kit), null, $kit->name);

        if ($auth->isRevoked()) {
            $item->state = StarterKitItem::STATE_REVOKED;
            $item->save();

            return;
        }

        $item->feature_authorization_id = $auth->id;
        $item->state = StarterKitItem::STATE_ACCEPTED;
        $item->save();

        StarterKitNotificationService::notify($item, $owner);

        if ($federate) {
            StarterKitFederationService::itemAdded($item);
        }
    }

    protected static function markRevoked(StarterKitItem $item): void
    {
        $wasAccepted = $item->isAccepted();
        $item->state = StarterKitItem::STATE_REVOKED;
        $item->save();

        StarterKitNotificationService::forget([$item]);

        if ($wasAccepted && $item->kit) {
            StarterKitFederationService::itemRemoved($item, $item->kit);
            $item->kit->touch();
        }
    }

    protected static function idOf(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_array($value)) {
            if (isset($value['id']) && is_string($value['id'])) {
                return $value['id'];
            }

            return array_is_list($value) && $value !== [] ? self::idOf($value[0]) : null;
        }

        return null;
    }
}
