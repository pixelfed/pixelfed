<?php

namespace App\Services\Federation;

use App\Federation\Validators\ReplyRequestValidator;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Models\Circle;
use App\Models\GatedBlock;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Models\UserDomainBlock;
use App\Services\ActivityPubFanoutService;
use App\Services\CircleService;
use App\Services\FractalService;
use App\Services\GatedConversationService;
use App\Services\Status\StatusAudienceService;
use App\Services\UserFilterService;
use App\Transformer\ActivityPub\Verb\Note;
use App\Util\ActivityPub\Helpers;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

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
        'replyAuthorization',
        'bto',
        'bcc',
        'audience',
        'proof',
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
        return $owner->permalink('/reply_authorizations/'.$gated->id.'/'.$gated->comment_revision);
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
        if ($gated->hasSignedRevision()) {
            return $gated->payload;
        }

        if (! $comment->local || $comment->id !== $gated->status_id || $comment->profile_id !== $gated->profile_id
            || ! $gated->isPending() || $gated->payload !== null) {
            throw new LogicException('No signed gated submission.');
        }

        $conversation ??= GatedConversation::query()->findOrFail($gated->conversation_id);
        $remote = ! $conversation->isLocal();
        $audience = $remote ? (array) $conversation->audience : [];
        $note = self::note($comment);
        $object = array_merge($note, [
            'id' => $gated->object_url,
            'type' => GatedConversationService::OBJECT_TYPE,
            'context' => $remote ? $conversation->container_url : self::containerUrl($root),
            'inReplyTo' => $gated->parent_url ?: ($root->object_url ?: $root->url()),
            'to' => $remote ? ($audience['to'] ?? []) : self::audience($root, 'to'),
            'cc' => $remote ? ($audience['cc'] ?? []) : self::audience($root, 'cc'),
            'commentRevision' => $gated->comment_revision,
        ]);

        if ($gated->comment_revision > 1) {
            $object['updated'] = self::publishedAt(now());
        }

        $signed = GatedProofService::sign($object, $comment->profile);
        if (! ReplyRequestValidator::comment($signed, $comment->profile->permalink())) {
            throw new LogicException('Invalid gated submission.');
        }

        $gated->update(['payload' => $signed, 'verified_at' => now()]);

        return $signed;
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

        $public = $root->scope === 'public' ? 'to' : 'cc';

        return $field === $public ? [self::PUBLIC] : [$root->profile->permalink('/followers')];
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
                'open' => [[self::PUBLIC], []],
                'anyone' => [$self, [self::PUBLIC]],
                'followers' => [[$owner->permalink('/followers')], [self::PUBLIC]],
                'following' => [[$owner->permalink('/following')], [self::PUBLIC]],
                'mentioned' => [array_values(array_unique([...$self, ...$root->mentions->map(fn ($profile) => $profile->permalink())->all()])), []],
                'circle' => [array_values(array_filter([...$self, $circle])), []],
                default => [$self, []],
            };

        $likes = CircleService::isScope($root->scope) ? array_values(array_filter([...$self, $circle])) : [self::PUBLIC];

        return [
            'canReply' => array_filter(['automaticApproval' => $automatic, 'manualApproval' => $manual]),
            'canLike' => ['automaticApproval' => $likes],
            'canAnnounce' => ['automaticApproval' => $self],
            'canQuote' => ['automaticApproval' => $self],
        ];
    }

    public static function document(array $object, array|string $context = self::CONTEXT): array
    {
        return ['@context' => $context, ...$object];
    }

    public static function stampObject(GatedComment $gated, Status $root, Profile $owner): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::stampUrl($gated, $owner),
            'type' => 'ReplyAuthorization',
            'attributedTo' => $owner->permalink(),
            'interactingObject' => $gated->object_url,
            'interactionTarget' => $root->url(),
            'commentRevision' => $gated->comment_revision,
            'conversationSequence' => $gated->conversation_sequence,
            'approvedProofValue' => $gated->payload['proof']['proofValue'],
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
            'replyAuthorization' => self::stampUrl($gated, $root->profile),
            'target' => self::containerUrl($root),
            'object' => $object,
        ];
    }

    public static function removeActivity(Status $root, GatedComment $gated, CarbonInterface $published): array
    {
        return [
            '@context' => self::RELAY_CONTEXT,
            ...self::relayEnvelope('removes', $root, $gated, $published),
            'type' => 'Remove',
            'target' => self::containerUrl($root),
            'object' => $gated->object_url,
        ];
    }

    public static function acceptActivity(GatedComment $gated, Profile $owner, Profile $commenter): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => $owner->permalink('#gated/accepts/'.$gated->id.'/'.$gated->comment_revision),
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
            '@context' => self::CONTEXT,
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
        $inboxes = CircleService::isScope($root->scope)
            ? self::circleInboxes(CircleService::postCircle($root->id))
            : self::supported(StatusAudienceService::inboxes($root, $root->profile));

        return self::allowedInboxes($root, $inboxes);
    }

    private static function allowedInboxes(Status $root, array $inboxes): array
    {
        $conversation = GatedConversationService::get($root->id);
        if (! $conversation || $root->local_only || ! $root->profile || $root->profile->status !== null
            || $root->profile->is_private || ! GatedConversationService::isRootScope($root->scope)) {
            return [];
        }

        $blocks = GatedBlock::query()->where('owner_profile_id', $root->profile_id)
            ->where(fn ($q) => $q->whereNull('conversation_id')->orWhere('conversation_id', $conversation['id']))
            ->get(['target_domain', 'target_profile_id']);
        $domains = UserDomainBlock::query()->where('profile_id', $root->profile_id)->pluck('domain')
            ->merge($blocks->pluck('target_domain'))->filter()->map(fn ($domain) => strtolower($domain))->flip();
        $accounts = $blocks->pluck('target_profile_id')->merge((array) UserFilterService::blocks($root->profile_id))->filter();
        $excluded = Profile::query()->whereIn('id', $accounts)->whereNotNull('domain')
            ->get(['inbox_url', 'sharedInbox'])->flatMap(fn ($profile) => [$profile->inbox_url, $profile->sharedInbox])->filter()->flip();
        $allowed = FederationPolicy::urlGate();

        return array_values(array_filter($inboxes, fn ($url) => ! isset($excluded[$url])
            && ! isset($domains[ReplyRequestValidator::host($url)]) && $allowed($url)));
    }

    public static function deliveryInboxes(array $activity, array $inboxes): array
    {
        $object = $activity['object'] ?? null;
        if (! is_array($object) || ($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE) {
            return $inboxes;
        }

        if (! self::enabled()) {
            return [];
        }

        if (($activity['type'] ?? null) === 'Add') {
            $gated = GatedComment::query()->where('authorization_url', $activity['replyAuthorization'] ?? null)
                ->where('object_url', $object['id'] ?? null)->where('state', GatedComment::STATE_ADMITTED)->first();
            if (! $gated?->hasSignedRevision() || $gated->conversation_sequence !== ($activity['conversationSequence'] ?? null)
                || $gated->payload['proof']['proofValue'] !== ($object['proof']['proofValue'] ?? null)) {
                return [];
            }

            $root = $gated->conversation?->status;
        } else {
            $root = Helpers::findExistingStatus($object['id'] ?? '');
        }

        if (! $root?->local || $root->profile?->permalink() !== ($activity['actor'] ?? null)
            || self::containerUrl($root) !== ($object['context'] ?? null)) {
            return [];
        }

        if ($root->scope === CircleService::SCOPE) {
            $inboxes = array_intersect($inboxes, self::circleInboxes(CircleService::postCircle($root->id)));
        }

        return self::allowedInboxes($root, $inboxes);
    }

    public static function currentDelivery(array $activity, Profile $from, Profile $to): bool
    {
        $type = $activity['type'] ?? null;
        if (in_array($type, ['Like', 'Undo', 'Announce'], true)) {
            return GatedLikeService::currentDelivery($activity, $from, $to);
        }
        if (! in_array($type, ['ReplyRequest', 'Update', 'Accept'], true)) {
            return true;
        }

        $accept = $type === 'Accept';
        $request = $accept ? ($activity['object'] ?? null) : ($activity['id'] ?? null);
        $gated = is_string($request) ? GatedComment::query()->where('request_url', $request)
            ->where('profile_id', $accept ? $to->id : $from->id)->first() : null;
        $model = $gated?->conversation;
        $root = $model?->status;
        $actor = $accept ? $to : $from;

        if (! self::enabled() || ! $root || ! $gated->hasSignedRevision() || $model->profile_id !== (int) ($accept ? $from->id : $to->id)
            || GatedConversationService::blocked(GatedConversationService::present($model), $actor)
            || ! GatedConversationService::rootVisibleTo($root, (int) $actor->id)) {
            return false;
        }

        if ($accept) {
            return $gated->isAdmitted() && $gated->authorization_url === ($activity['result'] ?? null);
        }

        $object = $activity[$type === 'ReplyRequest' ? 'instrument' : 'object'] ?? null;

        return $gated->isPending() && $gated->payload['proof']['proofValue'] === ($object['proof']['proofValue'] ?? null);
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
        $inboxes = self::rootInboxes($root);
        $conversation = GatedConversationService::get($root->id);

        if ($conversation && $commenter && $commenter->domain && $commenter->status === null
            && ! GatedConversationService::blocked($conversation, $commenter)
            && GatedConversationService::rootVisibleTo($root, (int) $commenter->id)) {
            $inboxes[] = $commenter->inbox_url ?: self::inbox($commenter);
        }

        return self::allowedInboxes($root, array_values(array_unique(array_filter($inboxes))));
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

        return array_values(array_unique(array_filter([...self::rootInboxes($root), ...($conversation->delivery_inboxes ?? []), ...$inboxes])));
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

        DB::transaction(function () use ($gated, $root, $inboxes) {
            $conversation = GatedConversation::query()->lockForUpdate()->find($gated->conversation_id);
            $current = GatedComment::query()->lockForUpdate()->find($gated->id);

            if (! $conversation || ! $current?->isAdmitted() || ! $current->hasSignedRevision()
                || $current->conversation_sequence !== $gated->conversation_sequence) {
                return;
            }

            $current->forceFill(['delivery_inboxes' => array_values(array_unique([...($current->delivery_inboxes ?? []), ...$inboxes]))])->saveQuietly();
            self::rememberInboxes($conversation, $inboxes);
            $activity = self::addActivity($root, $current, $current->payload, $current->event_at);
            DB::afterCommit(fn () => self::fanout($root->profile, $activity, $inboxes));
        });
    }

    private static function rememberInboxes(GatedConversation $conversation, array $inboxes): void
    {
        $known = $conversation->delivery_inboxes ?? [];
        if (array_diff($inboxes, $known)) {
            $conversation->forceFill(['delivery_inboxes' => array_values(array_unique([...$known, ...$inboxes]))])->saveQuietly();
        }
    }

    public static function relayRemove(GatedComment $gated, ?Status $comment = null): void
    {
        $context = self::localContext($gated);
        if (! $context || ! $gated->event_at || ! $gated->conversation_sequence) {
            return;
        }

        [, $root] = $context;
        $inboxes = $gated->delivery_inboxes ?? [];
        $commenter = Profile::query()->find($gated->profile_id);
        if ($commenter?->domain) {
            $inboxes[] = $commenter->inbox_url ?: self::inbox($commenter);
        }
        $activity = self::removeActivity($root, $gated, $gated->event_at);
        DB::afterCommit(fn () => self::fanout($root->profile, $activity, array_values(array_unique(array_filter($inboxes)))));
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
        $envelope = [
            'id' => $owner->permalink('#gated/'.$kind.'/'.$gated->id.'/'.$gated->conversation_sequence),
            'actor' => $owner->permalink(),
            'published' => self::publishedAt($published),
            'conversationSequence' => $gated->conversation_sequence,
        ];

        if ($kind === 'adds') {
            $envelope['to'] = self::audience($root, 'to');
            $envelope['cc'] = self::audience($root, 'cc');
        }

        return $envelope;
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

        DB::transaction(function () use ($conversation, $status, $activity, $inboxes) {
            $current = GatedConversation::query()->lockForUpdate()->find($conversation->id);
            if ($current) {
                self::rememberInboxes($current, $inboxes);
                DB::afterCommit(fn () => self::fanout($status->profile, $activity, $inboxes));
            }
        });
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

        if (! $root || ! $root->local || $root->local_only || ! $root->profile || $root->profile->domain !== null) {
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
        DeliverGatedActivity::dispatch((int) $from->id, (int) $to->id, $activity)->onQueue('high')->afterCommit();
    }
}
