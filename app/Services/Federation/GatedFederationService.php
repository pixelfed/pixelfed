<?php

namespace App\Services\Federation;

use App\Jobs\Federation\DeliverGatedActivity;
use App\Models\Circle;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Services\ActivityPubFanoutService;
use App\Services\CircleService;
use App\Services\FractalService;
use App\Services\GatedConversationService;
use App\Services\Status\StatusAudienceService;
use App\Transformer\ActivityPub\Verb\Note;
use App\Util\ActivityPub\Helpers;
use Carbon\CarbonInterface;

class GatedFederationService
{
    public const CONTEXT = [
        'https://www.w3.org/ns/activitystreams',
        'https://gotosocial.org/ns',
        'https://w3id.org/fep/044f',
        'https://w3id.org/fep/3a95',
    ];

    public const STAMP_CONTEXT = [
        'https://www.w3.org/ns/activitystreams',
        'https://gotosocial.org/ns',
    ];

    public const RELAY_CONTEXT = [
        'https://www.w3.org/ns/activitystreams',
        'https://w3id.org/fep/3a95',
    ];

    public const AS_CONTEXT = 'https://www.w3.org/ns/activitystreams';

    public const PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    public const PAGE_SIZE = 20;

    public const MAX_PAYLOAD = 65536;

    public const STRIPPED = [
        '@context',
        'type',
        'commentsEnabled',
        'capabilities',
        'replies',
        'replyApproval',
        'interactionPolicy',
        'context',
    ];

    public static function enabled(): bool
    {
        return GatedConversationService::enabled() && (bool) config_cache('federation.activitypub.enabled');
    }

    public static function containerUrl(Status $root): string
    {
        return ThreadCollectionService::contextUrl($root);
    }

    public static function stampUrl(GatedComment $gated, Profile $owner): string
    {
        return $owner->permalink('/reply_authorizations/'.$gated->id);
    }

    public static function rootObject(Status $root, GatedConversation $conversation): array
    {
        $note = self::note($root);
        unset($note['inReplyTo']);

        return array_merge(['id' => $note['id'], 'type' => GatedConversationService::OBJECT_TYPE], $note, [
            'to' => self::audience($root, 'to'),
            'cc' => self::audience($root, 'cc'),
            'context' => self::containerUrl($root),
            'interactionPolicy' => self::interactionPolicy($root, $conversation),
        ]);
    }

    public static function commentObject(Status $comment, Status $root, GatedComment $gated, ?GatedConversation $conversation = null): array
    {
        $conversation ??= GatedConversation::query()->find($gated->conversation_id);
        $remote = $conversation !== null && ! $conversation->isLocal();
        $audience = $remote ? (array) $conversation->audience : [];
        $note = self::note($comment);

        $object = array_merge(['id' => $note['id'], 'type' => GatedConversationService::OBJECT_TYPE], $note, [
            'context' => $remote ? $conversation->container_url : self::containerUrl($root),
            'to' => $remote ? ($audience['to'] ?? []) : self::audience($root, 'to'),
            'cc' => $remote ? ($audience['cc'] ?? []) : self::audience($root, 'cc'),
        ]);

        $stamp = match (true) {
            ! $gated->isAdmitted() => null,
            $remote => $gated->authorization_url,
            default => $root->profile ? self::stampUrl($gated, $root->profile) : null,
        };

        if ($stamp) {
            $object['replyAuthorization'] = $stamp;
        }

        return $object;
    }

    public static function audience(Status $root, string $field): array
    {
        if (CircleService::isScope($root->scope)) {
            $collection = self::circleCollection($root);

            return match (true) {
                $collection === null => [],
                $root->scope === CircleService::PUBLIC_SCOPE => $field === 'to' ? [self::PUBLIC] : [$collection],
                default => $field === 'to' ? [$collection] : [],
            };
        }

        return array_values(array_filter((array) $root->scopeToAudience($field), 'is_string'));
    }

    public static function circleCollection(Status $root): ?string
    {
        $circle = CircleService::postCircle($root->id);
        $model = $circle ? Circle::query()->find($circle['id']) : null;

        return $model?->collectionUrl();
    }

    public static function interactionPolicy(Status $root, GatedConversation $conversation): array
    {
        $owner = $root->profile;
        $self = [$owner->permalink()];
        $circle = $conversation->circle_id ? self::circleCollection($root) : null;

        [$automatic, $manual] = $conversation->isLocked() || $root->comments_disabled
            ? [$self, []]
            : match ($conversation->policyName()) {
                'anyone' => [$self, [self::PUBLIC]],
                'followers' => [[$owner->permalink('/followers')], [self::PUBLIC]],
                'following' => [[$owner->permalink('/following')], [self::PUBLIC]],
                'mentioned' => [array_values(array_unique([...$self, ...$root->mentions->map(fn ($profile) => $profile->permalink())->all()])), []],
                'circle' => [array_values(array_filter([...$self, $circle])), []],
                default => [$self, []],
            };

        $likes = CircleService::isScope($root->scope) ? array_values(array_filter([...$self, $circle])) : [self::PUBLIC];

        return [
            'canReply' => ['automaticApproval' => $automatic, 'manualApproval' => $manual],
            'canLike' => ['automaticApproval' => $likes, 'manualApproval' => []],
            'canAnnounce' => ['automaticApproval' => $self, 'manualApproval' => []],
            'canQuote' => ['automaticApproval' => $self, 'manualApproval' => []],
        ];
    }

    public static function document(array $object, array|string $context = self::CONTEXT): array
    {
        return ['@context' => $context, ...$object];
    }

    public static function stampObject(GatedComment $gated, Status $root, Profile $owner): array
    {
        return [
            '@context' => self::STAMP_CONTEXT,
            'id' => self::stampUrl($gated, $owner),
            'type' => 'ReplyAuthorization',
            'attributedTo' => $owner->permalink(),
            'interactingObject' => $gated->object_url,
            'interactionTarget' => $root->url(),
        ];
    }

    public static function createActivity(Status $root, GatedConversation $conversation): array
    {
        $object = self::rootObject($root, $conversation);

        return [
            '@context' => self::CONTEXT,
            'id' => $root->permalink(),
            'type' => 'Create',
            'actor' => $root->profile->permalink(),
            'published' => $object['published'] ?? now()->toAtomString(),
            'to' => $object['to'] ?? [],
            'cc' => $object['cc'] ?? [],
            'object' => $object,
        ];
    }

    public static function updateActivity(Status $root, GatedConversation $conversation): array
    {
        $now = now();
        $object = self::rootObject($root, $conversation);
        $object['updated'] = ($root->edited_at ?? $now)->toAtomString();

        return [
            '@context' => self::CONTEXT,
            'id' => $root->permalink('#updates/'.$now->getTimestampMs()),
            'type' => 'Update',
            'actor' => $root->profile->permalink(),
            'published' => $now->toAtomString(),
            'to' => $object['to'] ?? [],
            'cc' => $object['cc'] ?? [],
            'object' => $object,
        ];
    }

    public static function deleteActivity(Status $root, Profile $owner): array
    {
        return [
            '@context' => self::AS_CONTEXT,
            'id' => $root->permalink('#delete'),
            'type' => 'Delete',
            'actor' => $owner->permalink(),
            'to' => [self::PUBLIC],
            'object' => [
                'id' => $root->url(),
                'type' => 'Tombstone',
            ],
        ];
    }

    public static function addActivity(Status $root, GatedComment $gated, array $object, CarbonInterface $published): array
    {
        return [
            '@context' => self::RELAY_CONTEXT,
            ...self::relayEnvelope('adds', $root, $gated, $published),
            'type' => 'Add',
            'target' => self::containerUrl($root),
            'object' => $object,
        ];
    }

    public static function removeActivity(Status $root, GatedComment $gated, CarbonInterface $published): array
    {
        return [
            '@context' => self::AS_CONTEXT,
            ...self::relayEnvelope('removes', $root, $gated, $published),
            'type' => 'Remove',
            'target' => self::containerUrl($root),
            'object' => $gated->object_url,
        ];
    }

    public static function acceptActivity(GatedComment $gated, Profile $owner, Profile $commenter): array
    {
        return [
            '@context' => self::STAMP_CONTEXT,
            'id' => $owner->permalink('#gated/accepts/'.$gated->id),
            'type' => 'Accept',
            'actor' => $owner->permalink(),
            'to' => $commenter->permalink(),
            'object' => $gated->request_url,
            'result' => self::stampUrl($gated, $owner),
        ];
    }

    public static function rejectActivity(string $requestUrl, Profile $owner, Profile $commenter): array
    {
        return [
            '@context' => self::STAMP_CONTEXT,
            'id' => $owner->permalink('#gated/rejects/'.hash('xxh3', $requestUrl)),
            'type' => 'Reject',
            'actor' => $owner->permalink(),
            'to' => $commenter->permalink(),
            'object' => $requestUrl,
        ];
    }

    public static function supported(array $inboxes): array
    {
        $known = [];

        return array_values(array_filter(array_unique(array_filter($inboxes, 'is_string')), function (string $inbox) use (&$known) {
            $host = strtolower((string) parse_url($inbox, PHP_URL_HOST));

            if ($host === '' || Helpers::isLocalDomain($host)) {
                return false;
            }

            return $known[$host] ??= CapabilityService::supportsGatedConversations($host);
        }));
    }

    public static function rootInboxes(Status $root): array
    {
        if (CircleService::isScope($root->scope)) {
            return self::circleInboxes(CircleService::postCircle($root->id));
        }

        return self::supported(StatusAudienceService::inboxes($root, $root->profile));
    }

    public static function circleInboxes(?array $circle): array
    {
        if (! $circle) {
            return [];
        }

        return self::supported(Profile::query()
            ->whereIn('id', CircleService::memberIds($circle['id']))
            ->whereNotNull('domain')
            ->whereNull('status')
            ->pluck('inbox_url')
            ->all());
    }

    public static function relayInboxes(Status $root, GatedComment $gated, ?Status $comment): array
    {
        $commenter = Profile::query()->find($gated->profile_id);
        $direct = $commenter && $commenter->domain !== null ? [self::inbox($commenter)] : [];
        $others = [];

        if (CircleService::isScope($root->scope)) {
            return array_values(array_unique(array_filter([...self::rootInboxes($root), ...$direct])));
        }

        if ($comment && $comment->in_reply_to_profile_id && (int) $comment->in_reply_to_profile_id !== (int) $root->profile_id) {
            $others[] = self::inbox(Profile::query()->find($comment->in_reply_to_profile_id));
        }

        if ($comment) {
            foreach ($comment->mentions as $mentioned) {
                $others[] = self::inbox($mentioned);
            }
        }

        return array_values(array_unique(array_filter([
            ...self::rootInboxes($root),
            ...$direct,
            ...self::supported(array_filter($others)),
        ])));
    }

    public static function deletionInboxes(Status $root, GatedConversation $conversation): array
    {
        $commenters = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->whereIn('state', [GatedComment::STATE_ADMITTED, GatedComment::STATE_REMOVED])
            ->distinct()
            ->pluck('profile_id');

        $inboxes = Profile::query()
            ->whereIn('id', $commenters)
            ->whereNotNull('domain')
            ->get()
            ->map(fn (Profile $profile) => self::inbox($profile))
            ->all();

        return array_values(array_unique(array_filter([...self::rootInboxes($root), ...self::supported($inboxes)])));
    }

    public static function deliverLocal(Status $status): void
    {
        self::deliver($status, false);
    }

    public static function deliverUpdate(Status $status): void
    {
        self::deliver($status, true);
    }

    public static function deletion(Status $root, Profile $owner): ?array
    {
        if (! self::enabled() || ! $root->local || $owner->domain !== null) {
            return null;
        }

        if (GatedConversationService::isComment($root)) {
            return GatedRemoteService::deletion($root, $owner);
        }

        $conversation = GatedConversation::query()->where('status_id', $root->id)->first();

        if (! $conversation || ! $conversation->isLocal()) {
            return null;
        }

        $root->setRelation('profile', $owner);
        $inboxes = self::deletionInboxes($root, $conversation);

        return $inboxes === [] ? null : ['activity' => self::deleteActivity($root, $owner), 'inboxes' => $inboxes];
    }

    public static function relayAdd(GatedComment $gated, ?Status $comment = null): void
    {
        $context = self::localContext($gated);

        if (! $context || ! $gated->isAdmitted()) {
            return;
        }

        [, $root] = $context;
        $comment ??= Status::query()->find($gated->status_id);
        $inboxes = self::relayInboxes($root, $gated, $comment);

        if ($inboxes === []) {
            return;
        }

        $object = $comment && $comment->local
            ? self::commentObject($comment, $root, $gated)
            : $gated->payload;

        if (! is_array($object) || $object === []) {
            return;
        }

        $published = now();
        $gated->forceFill(['event_at' => $published])->saveQuietly();

        self::fanout($root->profile, self::addActivity($root, $gated, $object, $published), $inboxes);
    }

    public static function relayRemove(GatedComment $gated, ?Status $comment = null): void
    {
        $context = self::localContext($gated);

        if (! $context) {
            return;
        }

        [, $root] = $context;
        $comment ??= Status::query()->find($gated->status_id);
        $inboxes = self::relayInboxes($root, $gated, $comment);

        if ($inboxes === []) {
            return;
        }

        $published = now();
        $gated->forceFill(['event_at' => $published])->saveQuietly();

        self::fanout($root->profile, self::removeActivity($root, $gated, $published), $inboxes);
    }

    public static function accept(GatedComment $gated): void
    {
        $context = self::localContext($gated);
        $commenter = Profile::query()->find($gated->profile_id);

        if (! $context || ! $commenter || $commenter->domain === null || ! $gated->request_url || ! $gated->isAdmitted()) {
            return;
        }

        [, $root] = $context;

        self::send($root->profile, $commenter, self::acceptActivity($gated, $root->profile, $commenter));
    }

    public static function reject(string $requestUrl, Profile $owner, Profile $commenter): void
    {
        if (! self::enabled() || $commenter->domain === null) {
            return;
        }

        self::send($owner, $commenter, self::rejectActivity($requestUrl, $owner, $commenter));
    }

    public static function likeInbox(Status $status): string|false|null
    {
        $conversation = GatedConversationService::conversationFor($status);

        if ($conversation === null) {
            return GatedConversationService::isComment($status) ? false : null;
        }

        return self::inbox(Profile::query()->find($conversation['profile_id'])) ?? false;
    }

    public static function inbox(?Profile $profile): ?string
    {
        if (! $profile || $profile->domain === null) {
            return null;
        }

        $inbox = $profile->sharedInbox ?: $profile->inbox_url;

        return is_string($inbox) && $inbox !== '' ? $inbox : null;
    }

    public static function publishedAt(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function relayEnvelope(string $kind, Status $root, GatedComment $gated, CarbonInterface $published): array
    {
        $owner = $root->profile;
        $commenter = Profile::query()->find($gated->profile_id);
        $cc = self::audience($root, 'cc');

        if ($commenter && $commenter->domain !== null) {
            $cc[] = $commenter->permalink();
        }

        return [
            'id' => $owner->permalink('#gated/'.$kind.'/'.$gated->id.'/'.$published->getTimestampMs()),
            'actor' => $owner->permalink(),
            'published' => self::publishedAt($published),
            'to' => self::audience($root, 'to'),
            'cc' => array_values(array_unique($cc)),
        ];
    }

    private static function deliver(Status $status, bool $update): void
    {
        if (! self::enabled() || ! $status->local) {
            return;
        }

        if (GatedConversationService::isComment($status)) {
            $gated = GatedComment::query()->where('status_id', $status->id)->first();
            $conversation = $gated ? GatedConversation::query()->find($gated->conversation_id) : null;

            if ($conversation && ! $conversation->isLocal()) {
                $update ? GatedRemoteService::sendUpdate($gated, $status) : GatedRemoteService::sendRequest($gated, $status);
            } elseif ($gated && $gated->isAdmitted()) {
                self::relayAdd($gated, $status);
            }

            return;
        }

        $conversation = GatedConversation::query()->where('status_id', $status->id)->first();
        $inboxes = self::rootDeliverable($status, $conversation) ? self::rootInboxes($status) : [];

        if (! $conversation || $inboxes === []) {
            return;
        }

        $activity = $update ? self::updateActivity($status, $conversation) : self::createActivity($status, $conversation);

        self::fanout($status->profile, $activity, $inboxes);
    }

    private static function rootDeliverable(Status $root, ?GatedConversation $conversation): bool
    {
        return $conversation !== null
            && $conversation->isLocal()
            && ! $root->local_only
            && GatedConversationService::isRootScope($root->scope);
    }

    private static function localContext(GatedComment $gated): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        $conversation = GatedConversation::query()->find($gated->conversation_id);

        if (! $conversation || ! $conversation->isLocal()) {
            return null;
        }

        $root = Status::query()->find($conversation->status_id);

        if (! $root || ! $root->local || ! $root->profile || $root->profile->domain !== null) {
            return null;
        }

        return [$conversation, $root];
    }

    private static function note(Status $status): array
    {
        $data = FractalService::item($status, new Note);

        return array_filter(array_diff_key($data, array_flip(self::STRIPPED)), fn ($value) => $value !== null);
    }

    private static function fanout(?Profile $from, array $activity, array $inboxes): void
    {
        if (! $from || $from->domain !== null || $inboxes === []) {
            return;
        }

        ActivityPubFanoutService::dispatch($from, $activity, $inboxes);
    }

    private static function send(Profile $from, Profile $to, array $activity): void
    {
        DeliverGatedActivity::dispatch((int) $from->id, (int) $to->id, $activity)->onQueue('high');
    }
}
