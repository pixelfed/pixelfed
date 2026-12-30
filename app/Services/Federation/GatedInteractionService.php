<?php

namespace App\Services\Federation;

use App\Federation\Validators\ReplyRequestValidator;
use App\Models\Profile;
use App\Models\Status;
use App\Services\ActivityPubFetchService;
use App\Services\ActivityPubSignedFetchService;
use App\Services\GatedConversationService;
use App\Services\QuotePostService;
use App\Services\UserFilterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class GatedInteractionService
{
    public static function selfInteraction(Status $root, int $actorId): bool
    {
        return $actorId === (int) $root->profile_id && GatedConversationService::isProtected($root->id)
            && ! $root->in_reply_to_id && ! $root->reblog_of_id
            && in_array($root->scope, ['public', 'unlisted'], true)
            && $root->profile && $root->profile->status === null && ! $root->profile->is_private;
    }

    public static function visible(Status $root, ?int $viewerId): bool
    {
        if (! self::selfInteraction($root, (int) $root->profile_id)) {
            return false;
        }

        if (! $viewerId || $viewerId === (int) $root->profile_id) {
            return true;
        }

        $viewer = Profile::find($viewerId);
        $conversation = GatedConversationService::get($root->id);

        return $viewer && $conversation && ! GatedConversationService::blocked($conversation, $viewer)
            && ! in_array($root->profile_id, (array) UserFilterService::blocks($viewerId));
    }

    public static function guard(Request $request, Status $root): void
    {
        abort_unless(GatedFederationService::enabled() && ! $root->local_only, 404);
        $signer = ActivityPubSignedFetchService::verify($request, true);
        abort_unless($signer, 401);
        abort_unless(self::visible($root, (int) $signer->id), 404);
    }

    public static function announceUrl(Status $share): string
    {
        return $share->profile->permalink('/announce_authorizations/'.$share->id);
    }

    public static function announceStamp(Status $share, Status $root): array
    {
        return [
            '@context' => GatedFederationService::STAMP_CONTEXT,
            'id' => self::announceUrl($share),
            'type' => 'AnnounceAuthorization',
            'attributedTo' => $root->profile->permalink(),
            'interactingObject' => $share->permalink(),
            'interactionTarget' => QuotePostService::objectUrl($root),
        ];
    }

    public static function acceptsShare(Status $root, Profile $actor, ?Profile $signer, array $activity): bool
    {
        return ($activity['type'] ?? null) === 'Announce' && $root->scope === 'public' && $actor->domain && $signer && $signer->is($actor)
            && self::selfInteraction($root, (int) $actor->id)
            && ReplyRequestValidator::activity($activity, $actor->permalink())
            && in_array(GatedFederationService::PUBLIC, ReplyRequestValidator::addresses($activity['to'] ?? []) ?? [], true)
            && ($activity['object'] ?? null) === QuotePostService::objectUrl($root)
            && self::verify($root, 'AnnounceAuthorization', $activity['announceAuthorization'] ?? null, $activity['id'], true);
    }

    public static function showShare(int $id, int $rootId, ?int $viewerId): bool
    {
        $root = Status::find($rootId);
        $share = Status::find($id);

        if (! $root || ! $share || (int) $share->reblog_of_id !== $rootId || $root->scope !== 'public'
            || (int) $share->profile_id !== (int) $root->profile_id || ! self::visible($root, $viewerId)) {
            return false;
        }

        if (! $root->profile->domain) {
            return true;
        }

        $data = json_decode((string) $share->entities, true);

        return self::verify($root, 'AnnounceAuthorization', $data['announceAuthorization'] ?? null, $data['id'] ?? null);
    }

    public static function verify(Status $root, string $type, mixed $url, mixed $interaction, bool $fresh = false): bool
    {
        $owner = $root->profile?->remote_url;
        if (! GatedFederationService::enabled() || ! $owner || ! is_string($url) || ! is_string($interaction)
            || ! ReplyRequestValidator::sameOrigin($url, $owner) || ! ReplyRequestValidator::sameOrigin($interaction, $owner)) {
            return false;
        }

        $key = self::key($owner, $url);
        $expected = [
            'id' => $url,
            'type' => $type,
            'attributedTo' => $owner,
            'interactingObject' => $interaction,
            'interactionTarget' => QuotePostService::objectUrl($root),
        ];

        $cached = Cache::get($key);
        if ($cached === false || (! $fresh && $cached !== null)) {
            return $cached === $expected;
        }

        $freshFor = 3600;
        $stamp = ActivityPubFetchService::fetchRequest($url, true, direct: true, freshFor: $freshFor);

        if (! is_array($stamp)) {
            Cache::put($key, false, 60);

            return false;
        }

        foreach ($expected as $field => $value) {
            if (($stamp[$field] ?? null) !== $value) {
                return false;
            }
        }

        Cache::put($key, $expected, $freshFor);

        return true;
    }

    public static function knownStamp(array $activity): ?string
    {
        $object = $activity['object'] ?? null;
        $url = ReplyRequestValidator::url(is_array($object) ? ($object['id'] ?? null) : $object);
        $actor = ReplyRequestValidator::url($activity['actor'] ?? null);

        return $url && $actor && is_array(Cache::get(self::key($actor, $url))) ? $url : null;
    }

    public static function revoked(Profile $actor, string $id): void
    {
        if ($actor->domain && ReplyRequestValidator::sameOrigin($id, $actor->permalink())) {
            Cache::put(self::key($actor->permalink(), $id), false, 86400);
        }
    }

    private static function key(string $owner, string $url): string
    {
        return 'pf:gated:interaction:'.hash('sha256', $owner."\n".$url);
    }
}
