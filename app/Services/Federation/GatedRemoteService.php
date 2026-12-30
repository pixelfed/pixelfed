<?php

namespace App\Services\Federation;

use App\Federation\Handlers\GatedConversationHandler;
use App\Federation\Validators\ReplyRequestValidator;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Jobs\Federation\SyncGatedContainer;
use App\Jobs\StatusPipeline\StatusRemoteUpdatePipeline;
use App\Jobs\StatusPipeline\StatusTagsPipeline;
use App\Models\Circle;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Services\ActivityPubFetchService;
use App\Services\CircleService;
use App\Services\GatedConversationService;
use App\Services\PostLanguageService;
use App\Services\QuotePostService;
use App\Services\SanitizeService;
use App\Services\StatusService;
use App\Util\ActivityPub\Helpers;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GatedRemoteService
{
    public const SYNC_LOCK = 'pf:gated:sync:touch:';

    public const SYNC_EVERY = 600;

    public const SYNC_PAGES = 20;

    public const SYNC_ITEMS = 400;

    public const SETTLE = 900;

    public static function storeRoot(array $payload, Profile $signer): void
    {
        $object = $payload['object'] ?? null;

        if (! GatedFederationService::enabled() || ! is_array($object) || array_is_list($object) || isset($object['inReplyTo'])) {
            return;
        }

        if (($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE) {
            return;
        }

        $actor = $signer->remote_url;

        if ($signer->domain === null || ! $actor || ($payload['actor'] ?? null) !== $actor || ($object['attributedTo'] ?? null) !== $actor) {
            return;
        }

        $id = ReplyRequestValidator::url($object['id'] ?? null);
        $context = ReplyRequestValidator::url($object['context'] ?? null);
        $host = ReplyRequestValidator::host($actor);

        if (! $id || ! $context || ReplyRequestValidator::host($id) !== $host || ReplyRequestValidator::host($context) !== $host) {
            return;
        }

        $to = ReplyRequestValidator::addresses($object['to'] ?? []);
        $cc = ReplyRequestValidator::addresses($object['cc'] ?? []);
        $published = $object['published'] ?? null;

        if ($to === null || $cc === null || ! is_string($published) || ! Helpers::validateTimestamp($published)) {
            return;
        }

        if (! is_array($object['interactionPolicy'] ?? null)) {
            return;
        }

        $public = in_array(GatedFederationService::PUBLIC, [...$to, ...$cc], true);
        $circle = self::circleFor([...$to, ...$cc], $object['interactionPolicy'], $signer);

        if (! $public && ! $circle) {
            return;
        }

        $automatic = ReplyRequestValidator::addresses($object['interactionPolicy']['canReply']['automaticApproval'] ?? []) ?? [];
        $commentCircle = $circle ?? self::circleFor($automatic, $object['interactionPolicy'], $signer);

        foreach (['content', 'summary'] as $field) {
            if (isset($object[$field]) && ! is_string($object[$field])) {
                return;
            }
        }

        $url = is_string($object['url'] ?? null) && ReplyRequestValidator::host($object['url']) === $host ? $object['url'] : $id;

        $taken = Status::withTrashed()->where(fn ($query) => $query->where('object_url', $id)->orWhere('uri', $url))->exists()
            || GatedConversation::query()->where('container_url', $context)->exists();

        if ($taken) {
            return;
        }

        $scope = $circle
            ? ($public ? CircleService::PUBLIC_SCOPE : CircleService::SCOPE)
            : Helpers::getScope($object, $url);

        if ($signer->unlisted && $scope === 'public') {
            $scope = 'unlisted';
        }

        if (! GatedConversationService::isRootScope($scope)) {
            return;
        }

        $sensitive = Helpers::getSensitive($object, $url) || (bool) $signer->cw;
        [$policy, $locked] = self::policy($object['interactionPolicy'], $signer);

        if ($commentCircle) {
            $policy = GatedConversation::POLICY_CIRCLE;
        }

        $status = DB::transaction(function () use ($url, $signer, $id, $object, $published, $sensitive, $scope, $context, $policy, $locked, $circle, $commentCircle) {
            $status = $circle
                ? self::insertCircleRoot($url, $signer, $id, $object, $published, $sensitive, $scope)
                : Helpers::createOrUpdateStatus($url, $signer, $id, $object, $published, null, $sensitive, $scope, false);

            if (! $status) {
                return null;
            }

            GatedConversation::create([
                'status_id' => $status->id,
                'profile_id' => $signer->id,
                'circle_id' => $commentCircle?->id,
                'container_url' => $context,
                'audience' => ['to' => $object['to'] ?? [], 'cc' => $object['cc'] ?? []],
                'reply_policy' => $policy,
                'locked_at' => $locked ? now() : null,
            ]);

            return $status;
        });

        if (! $status) {
            return;
        }

        Helpers::importNoteAttachment($object, $status);

        if (! empty($object['tag']) && is_array($object['tag'])) {
            StatusTagsPipeline::dispatch($object, $status);
        }

        if ($circle) {
            CircleService::posted($circle->id);

            return;
        }

        Helpers::handleStatusPostProcessing($status, $signer->id, $url);
    }

    public static function resolve(array $object, string $fetchedFrom): ?Status
    {
        if (! GatedFederationService::enabled() || ! self::isRootObject($object)) {
            return null;
        }

        $id = ReplyRequestValidator::url($object['id'] ?? null);
        $actor = ReplyRequestValidator::url($object['attributedTo'] ?? null);
        $host = $id ? ReplyRequestValidator::host($id) : null;

        if (! $id || ! $actor || ReplyRequestValidator::host($actor) !== $host) {
            return null;
        }

        $known = Status::query()->whereNull('reblog_of_id')->where(fn ($query) => $query->where('object_url', $id)->orWhere('uri', $id))->first();

        if ($known) {
            return $known;
        }

        if (ReplyRequestValidator::host($fetchedFrom) !== $host) {
            $object = json_decode((string) ActivityPubFetchService::get($id), true);

            if (! is_array($object) || ($object['id'] ?? null) !== $id || ($object['attributedTo'] ?? null) !== $actor || ! self::isRootObject($object)) {
                return null;
            }
        }

        $author = Helpers::profileFetch($actor);

        if (! $author || $author->domain === null || $author->remote_url !== $actor) {
            return null;
        }

        self::storeRoot(['actor' => $actor, 'object' => $object], $author);

        return Status::query()->whereNull('reblog_of_id')->where('object_url', $id)->first();
    }

    private static function isRootObject(array $object): bool
    {
        return ! array_is_list($object)
            && ($object['type'] ?? null) === GatedConversationService::OBJECT_TYPE
            && ! isset($object['inReplyTo']);
    }

    private static function circleFor(array $addresses, array $interactionPolicy, Profile $owner): ?Circle
    {
        // A locked Circle post names only the author in canReply, while
        // canLike still names the Circle. Accept either approval list as
        // evidence that an audience address is the author's Circle, or a
        // post published with comments locked is dropped entirely and a
        // later unlock Update is ignored because the post is unknown.
        // The lock itself is preserved separately via locked_at.
        $reply = ReplyRequestValidator::addresses($interactionPolicy['canReply']['automaticApproval'] ?? []) ?? [];
        $like = ReplyRequestValidator::addresses($interactionPolicy['canLike']['automaticApproval'] ?? []) ?? [];
        $automatic = array_values(array_unique([...$reply, ...$like]));
        $host = ReplyRequestValidator::host((string) $owner->remote_url);
        $skip = array_filter([GatedFederationService::PUBLIC, $owner->remote_url, $owner->followers_url, $owner->remote_url.'/followers']);

        foreach (array_values(array_intersect($addresses, $automatic)) as $address) {
            if (in_array($address, $skip, true) || ReplyRequestValidator::host($address) !== $host) {
                continue;
            }

            $discover = str_contains((string) parse_url($address, PHP_URL_PATH), '/circles/');
            $circle = CircleFederationService::remoteCircle($address, $owner, $discover);

            if ($circle) {
                return $circle;
            }
        }

        return null;
    }

    private static function insertCircleRoot(string $url, Profile $owner, string $id, array $object, string $published, bool $sensitive, string $scope): ?Status
    {
        $sanitize = app(SanitizeService::class);
        $html = $sanitize->html((string) ($object['content'] ?? ''));
        $summary = $sensitive && isset($object['summary']) ? strip_tags($sanitize->html($object['summary'])) : null;

        $status = new Status;
        $status->forceFill([
            'profile_id' => $owner->id,
            'uri' => $url,
            'url' => $url,
            'object_url' => $id,
            'caption' => strip_tags($html),
            'rendered' => $html,
            'created_at' => Carbon::parse($published)->utc(),
            'local' => false,
            'is_nsfw' => $sensitive,
            'cw_summary' => $summary,
            'scope' => $scope,
            'visibility' => CircleService::VISIBILITY,
            'type' => 'text',
            'comments_disabled' => false,
            'quote_policy' => QuotePostService::remotePolicyFlags($object, $owner),
            'language' => PostLanguageService::fromObject($object),
        ]);

        try {
            $status->save();
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        return $status;
    }

    public static function updateRoot(array $payload, ?Profile $signer): bool
    {
        $object = $payload['object'] ?? null;
        $id = is_array($object) ? ReplyRequestValidator::url($object['id'] ?? null) : null;
        $root = $id ? Status::query()->where('object_url', $id)->whereNull('in_reply_to_id')->first() : null;
        $conversation = $root ? GatedConversation::query()->where('status_id', $root->id)->first() : null;

        if (! $root || ! $conversation || $conversation->isLocal()) {
            return false;
        }

        if (
            ! $signer
            || ($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE
            || (int) $conversation->profile_id !== (int) $signer->id
            || ($payload['actor'] ?? null) !== $signer->remote_url
            || ($object['attributedTo'] ?? null) !== $signer->remote_url
            || isset($object['inReplyTo'])
            || (isset($object['context']) && $object['context'] !== $conversation->container_url)
        ) {
            return true;
        }

        (new StatusRemoteUpdatePipeline($object))->handle();

        if (is_array($object['interactionPolicy'] ?? null)) {
            [$policy, $locked] = self::policy($object['interactionPolicy'], $signer);
            $conversation->reply_policy = $conversation->circle_id ? GatedConversation::POLICY_CIRCLE : $policy;
            $conversation->locked_at = $locked ? ($conversation->locked_at ?? now()) : null;
        }

        $to = ReplyRequestValidator::addresses($object['to'] ?? null);
        $cc = ReplyRequestValidator::addresses($object['cc'] ?? null);

        if ($to !== null && $cc !== null && in_array(GatedFederationService::PUBLIC, [...$to, ...$cc], true)) {
            $conversation->audience = ['to' => $object['to'], 'cc' => $object['cc']];
        }

        $conversation->save();
        StatusService::del($root->id);

        return true;
    }

    public static function add(array $payload, Closure $signer): bool
    {
        $conversation = self::targetConversation($payload);

        if (! $conversation) {
            return false;
        }

        $owner = self::owner($conversation, $payload, $signer());
        $root = $owner ? Status::query()->find($conversation->status_id) : null;
        $object = $payload['object'] ?? null;
        $published = self::time($payload['published'] ?? null);

        if (! $root || ! $published || ! is_array($object) || array_is_list($object)) {
            return true;
        }

        if (($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE || ($object['context'] ?? null) !== $conversation->container_url) {
            return true;
        }

        $id = ReplyRequestValidator::url($object['id'] ?? null);

        if (! $id) {
            return true;
        }

        self::admit($conversation, $root, $owner, $object, $published, false);

        $held = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->where('object_url', $id)
            ->where('state', GatedComment::STATE_ADMITTED)
            ->exists();

        if (! $held) {
            SyncGatedContainer::dispatch((int) $conversation->id)->delay(now()->addSeconds(self::SYNC_EVERY))->onQueue('low');
        }

        return true;
    }

    public static function remove(array $payload, Closure $signer): bool
    {
        $conversation = self::targetConversation($payload);

        if (! $conversation) {
            return false;
        }

        $owner = self::owner($conversation, $payload, $signer());
        $published = self::time($payload['published'] ?? null);
        $object = $payload['object'] ?? null;
        $id = ReplyRequestValidator::url(is_array($object) ? ($object['id'] ?? null) : $object);

        if (! $owner || ! $published || ! $id) {
            return true;
        }

        $gated = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->where('object_url', $id)
            ->first();

        if (! $gated || ($gated->event_at && $published->lt($gated->event_at))) {
            return true;
        }

        if ($gated->isAdmitted() || $gated->isPending()) {
            GatedConversationService::remove($gated, $owner);
        }

        GatedComment::query()->whereKey($gated->id)->update(['event_at' => $published]);

        return true;
    }

    public static function answer(array $payload, Closure $signer, bool $accepted): bool
    {
        $object = $payload['object'] ?? null;
        $url = is_array($object) ? ($object['id'] ?? null) : $object;
        $id = self::requestId($url);

        if ($id === null) {
            return false;
        }

        $gated = GatedComment::query()->find($id);
        $conversation = $gated && $gated->request_url === $url ? GatedConversation::query()->find($gated->conversation_id) : null;
        $owner = $conversation && ! $conversation->isLocal() ? self::owner($conversation, $payload, $signer()) : null;

        if (! $gated || ! $owner) {
            return true;
        }

        if (! $accepted) {
            if ($gated->isPending()) {
                GatedConversationService::decline($gated, $owner);
            }

            return true;
        }

        if ($gated->isPending()) {
            GatedConversationService::approve($gated, $owner);
        }

        $result = $payload['result'] ?? null;
        $stamp = ReplyRequestValidator::url(is_array($result) ? ($result['id'] ?? null) : $result);

        if ($stamp && ReplyRequestValidator::host($stamp) === strtolower((string) $owner->domain) && $gated->fresh()?->isAdmitted()) {
            GatedComment::query()->whereKey($gated->id)->update(['authorization_url' => $stamp]);
        }

        return true;
    }

    public static function requestUrl(GatedComment $gated, Profile $commenter): string
    {
        return $commenter->permalink('#gated/requests/'.$gated->id);
    }

    public static function sendRequest(GatedComment $gated, Status $comment): void
    {
        $context = self::remoteContext($gated);
        $commenter = $comment->profile;

        if (! $context || ! $commenter || $commenter->domain !== null || ! $gated->isPending() || $gated->request_url) {
            return;
        }

        [$conversation, $root, $owner] = $context;
        $url = self::requestUrl($gated, $commenter);

        GatedComment::query()->whereKey($gated->id)->update(['request_url' => $url]);
        $gated->request_url = $url;

        DeliverGatedActivity::dispatch((int) $commenter->id, (int) $owner->id, [
            '@context' => GatedFederationService::CONTEXT,
            'id' => $url,
            'type' => 'ReplyRequest',
            'actor' => $commenter->permalink(),
            'to' => $owner->remote_url,
            'object' => $root->object_url,
            'instrument' => GatedFederationService::commentObject($comment, $root, $gated, $conversation),
        ])->onQueue('high');
    }

    public static function resendUnsent(): int
    {
        $remote = GatedConversation::query()->whereNotNull('container_url')->select('id');
        $resent = 0;

        GatedComment::query()
            ->whereNull('request_url')
            ->whereIn('state', [GatedComment::STATE_ADMITTED, GatedComment::STATE_REMOVED])
            ->whereIn('conversation_id', $remote)
            ->chunkById(200, function ($rows) use (&$resent) {
                foreach ($rows as $gated) {
                    $comment = Status::query()->find($gated->status_id);

                    if (! $comment || ! $comment->local || $comment->scope !== GatedConversationService::SCOPE) {
                        continue;
                    }

                    $wasAdmitted = $gated->isAdmitted();

                    $gated->update([
                        'state' => GatedComment::STATE_PENDING,
                        'decided_at' => null,
                        'decided_by' => null,
                        'event_at' => null,
                        'authorization_url' => null,
                    ]);

                    if ($wasAdmitted && $comment->in_reply_to_id) {
                        Status::whereKey($comment->in_reply_to_id)->where('reply_count', '>', 0)->decrement('reply_count');
                        StatusService::del($comment->in_reply_to_id);
                    }

                    GatedConversation::query()->whereKey($gated->conversation_id)->toBase()->update([
                        'comments_count' => GatedComment::query()
                            ->where('conversation_id', $gated->conversation_id)
                            ->where('state', GatedComment::STATE_ADMITTED)
                            ->count(),
                    ]);
                    GatedConversationService::forget(GatedConversation::query()->whereKey($gated->conversation_id)->value('status_id'));
                    StatusService::del($comment->id);

                    self::sendRequest($gated->fresh(), $comment);
                    $resent++;
                }
            });

        return $resent;
    }

    public static function sendUpdate(GatedComment $gated, Status $comment): void
    {
        $context = self::remoteContext($gated);
        $commenter = $comment->profile;

        if (! $context || ! $commenter || ! $gated->request_url || ! ($gated->isPending() || $gated->isAdmitted())) {
            return;
        }

        [$conversation, $root, $owner] = $context;
        $now = now();
        $object = GatedFederationService::commentObject($comment, $root, $gated, $conversation);
        $object['updated'] = ($comment->edited_at ?? $now)->toAtomString();

        DeliverGatedActivity::dispatch((int) $commenter->id, (int) $owner->id, [
            '@context' => GatedFederationService::CONTEXT,
            'id' => $comment->permalink('#updates/'.$now->getTimestampMs()),
            'type' => 'Update',
            'actor' => $commenter->permalink(),
            'to' => $owner->remote_url,
            'object' => $object,
        ])->onQueue('high');
    }

    public static function deletion(Status $comment, Profile $author): ?array
    {
        $gated = GatedComment::query()->where('status_id', $comment->id)->first();
        $context = $gated ? self::remoteContext($gated) : null;

        if (! $context || ! $gated->request_url || ! ($gated->isPending() || $gated->isAdmitted())) {
            return null;
        }

        $inbox = GatedFederationService::inbox($context[2]);

        return $inbox === null ? null : [
            'activity' => [
                '@context' => GatedFederationService::AS_CONTEXT,
                'id' => $comment->permalink('#delete'),
                'type' => 'Delete',
                'actor' => $author->permalink(),
                'to' => [$context[2]->remote_url],
                'object' => [
                    'id' => $comment->url(),
                    'type' => 'Tombstone',
                ],
            ],
            'inboxes' => [$inbox],
        ];
    }

    public static function touch(int|string|null $statusId): void
    {
        $conversation = GatedConversationService::get($statusId);

        if (! $conversation) {
            $info = GatedConversationService::comment($statusId);
            $conversation = $info ? GatedConversationService::get($info['root_id']) : null;
        }

        if (! $conversation || $conversation['container_url'] === null || ! GatedFederationService::enabled()) {
            return;
        }

        if (Cache::add(self::SYNC_LOCK.$conversation['id'], 1, self::SYNC_EVERY)) {
            SyncGatedContainer::dispatch((int) $conversation['id'])->onQueue('low');
        }
    }

    public static function sync(GatedConversation $conversation): void
    {
        if (! GatedFederationService::enabled() || $conversation->isLocal()) {
            return;
        }

        $root = Status::query()->find($conversation->status_id);
        $owner = Profile::query()->find($conversation->profile_id);

        if (! $root || ! $owner || $owner->domain === null || $owner->status !== null) {
            return;
        }

        $collection = self::fetch($conversation->container_url);

        if (
            ! $collection
            || ($collection['id'] ?? null) !== $conversation->container_url
            || ($collection['attributedTo'] ?? null) !== $owner->remote_url
            || ! in_array($collection['type'] ?? null, ['OrderedCollection', 'Collection'], true)
        ) {
            GatedConversation::query()->whereKey($conversation->id)->toBase()->update(['synced_at' => now()]);

            return;
        }

        [$items, $complete] = self::walk($collection, $conversation->container_url);
        $listed = [];

        foreach (array_reverse($items) as $item) {
            $id = ReplyRequestValidator::url(is_array($item) ? ($item['id'] ?? null) : $item);

            if (! $id) {
                continue;
            }

            $listed[$id] = true;

            $held = GatedComment::query()
                ->where('conversation_id', $conversation->id)
                ->where('object_url', $id)
                ->where('state', GatedComment::STATE_ADMITTED)
                ->exists();

            if ($held) {
                continue;
            }

            if (Helpers::isLocalDomain(ReplyRequestValidator::host($id))) {
                self::admit($conversation, $root, $owner, ['id' => $id], null, true);

                continue;
            }

            $object = is_array($item) ? $item : self::fetchComment($id);

            if ($object && ($object['context'] ?? null) === $conversation->container_url) {
                self::admit($conversation, $root, $owner, $object, null, ! is_array($item));
            }
        }

        if ($complete) {
            GatedComment::query()
                ->where('conversation_id', $conversation->id)
                ->where('state', GatedComment::STATE_ADMITTED)
                ->where('updated_at', '<', now()->subSeconds(self::SETTLE))
                ->get()
                ->reject(fn (GatedComment $gated) => isset($listed[$gated->object_url]))
                ->each(fn (GatedComment $gated) => GatedConversationService::remove($gated, $owner));
        }

        GatedConversation::query()->whereKey($conversation->id)->toBase()->update(['synced_at' => now()]);
    }

    public static function policy(array $interactionPolicy, Profile $owner): array
    {
        $reply = is_array($interactionPolicy['canReply'] ?? null) ? $interactionPolicy['canReply'] : [];
        $automatic = ReplyRequestValidator::addresses($reply['automaticApproval'] ?? []) ?? [];
        $manual = ReplyRequestValidator::addresses($reply['manualApproval'] ?? []) ?? [];
        $self = array_filter([$owner->remote_url]);
        $followers = array_filter([$owner->followers_url, $owner->remote_url.'/followers']);
        $following = $owner->remote_url.'/following';

        if (array_diff($automatic, $self) === [] && $manual === []) {
            return [GatedConversation::POLICY_ANYONE, true];
        }

        $policy = match (true) {
            in_array(GatedFederationService::PUBLIC, $automatic, true) => GatedConversation::POLICY_OPEN,
            array_intersect($followers, $automatic) !== [] => GatedConversation::POLICY_FOLLOWERS,
            in_array($following, $automatic, true) => GatedConversation::POLICY_FOLLOWING,
            in_array(GatedFederationService::PUBLIC, $manual, true) => GatedConversation::POLICY_ANYONE,
            default => GatedConversation::POLICY_MENTIONED,
        };

        return [$policy, false];
    }

    private static function admit(GatedConversation $conversation, Status $root, Profile $owner, array $object, ?CarbonInterface $published, bool $trusted): void
    {
        $id = ReplyRequestValidator::url($object['id'] ?? null);

        if (! $id) {
            return;
        }

        $existing = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->where('object_url', $id)
            ->first();

        if ($existing && $published && $existing->event_at && $published->lt($existing->event_at)) {
            return;
        }

        if (Helpers::isLocalDomain(ReplyRequestValidator::host($id))) {
            if ($existing) {
                self::confirmOwn($existing, $owner, $object, $published);
            }

            return;
        }

        $comment = $trusted ? $object : self::authentic($object, $owner);

        if (! $comment || ($comment['context'] ?? null) !== $conversation->container_url) {
            return;
        }

        if (! is_string($comment['attributedTo'] ?? null) || ! ReplyRequestValidator::comment($comment, $comment['attributedTo'])) {
            return;
        }

        if ($existing && $existing->isAdmitted() && $existing->status_id) {
            (new StatusRemoteUpdatePipeline($comment))->handle();
            GatedComment::query()->whereKey($existing->id)->update(['event_at' => $published ?? now()]);

            return;
        }

        $author = Helpers::profileFetch($comment['attributedTo']);
        $parent = self::parent($comment['inReplyTo'] ?? null, $root, $conversation);

        if (! $author || $author->domain === null || $author->status !== null || ! $parent) {
            return;
        }

        if ($author->remote_url !== $comment['attributedTo'] || GatedConversationService::blocked(GatedConversationService::present($conversation), $author)) {
            return;
        }

        $existing?->delete();

        $status = GatedConversationHandler::store($author, $comment, $parent);

        if (! $status) {
            return;
        }

        GatedConversationService::record(GatedConversationService::present($conversation), $parent, $status, GatedConversationService::YES, [
            'object_url' => $id,
            'event_at' => $published ?? now(),
        ]);

        StatusTagsPipeline::dispatch($comment, $status);
    }

    private static function confirmOwn(GatedComment $gated, Profile $owner, array $object, ?CarbonInterface $published): void
    {
        $comment = Status::query()->find($gated->status_id);

        if (! $comment || ! $comment->local) {
            return;
        }

        if ($gated->isPending()) {
            GatedConversationService::approve($gated, $owner);
        }

        $stamp = ReplyRequestValidator::url($object['replyAuthorization'] ?? null);
        $changes = ['event_at' => $published ?? now()];

        if ($stamp && ReplyRequestValidator::host($stamp) === strtolower((string) $owner->domain) && ! $gated->authorization_url) {
            $changes['authorization_url'] = $stamp;
        }

        GatedComment::query()->whereKey($gated->id)->update($changes);
    }

    private static function authentic(array $object, Profile $owner): ?array
    {
        $id = ReplyRequestValidator::url($object['id'] ?? null);
        $author = $object['attributedTo'] ?? null;

        if (! $id || ! is_string($author) || ReplyRequestValidator::host($author) !== ReplyRequestValidator::host($id)) {
            return null;
        }

        if (($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE) {
            return null;
        }

        if (ReplyRequestValidator::host($id) === ReplyRequestValidator::host((string) $owner->remote_url)) {
            return $object;
        }

        $fetched = self::fetchComment($id);

        return $fetched && $fetched['attributedTo'] === $author ? $fetched : null;
    }

    private static function fetchComment(string $id): ?array
    {
        $object = self::fetch($id);
        $author = $object['attributedTo'] ?? null;

        if (
            ! $object
            || ($object['id'] ?? null) !== $id
            || ($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE
            || ! is_string($author)
            || ReplyRequestValidator::host($author) !== ReplyRequestValidator::host($id)
        ) {
            return null;
        }

        return $object;
    }

    private static function parent(mixed $inReplyTo, Status $root, GatedConversation $conversation): ?Status
    {
        if (! is_string($inReplyTo) || $inReplyTo === '') {
            return null;
        }

        if ($inReplyTo === $root->object_url) {
            return $root;
        }

        $gated = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->where('object_url', $inReplyTo)
            ->where('state', GatedComment::STATE_ADMITTED)
            ->first();

        return $gated && $gated->status_id ? Status::query()->find($gated->status_id) : null;
    }

    private static function walk(array $collection, string $base): array
    {
        $items = [];
        $page = $collection['first'] ?? $collection;
        $pages = 0;

        while ($pages < self::SYNC_PAGES) {
            if (is_string($page)) {
                $page = ReplyRequestValidator::host($page) === ReplyRequestValidator::host($base) ? self::fetch($page) : null;
            }

            if (! is_array($page)) {
                return [$items, false];
            }

            $pages++;

            foreach ((array) ($page['orderedItems'] ?? $page['items'] ?? []) as $item) {
                if (count($items) >= self::SYNC_ITEMS) {
                    return [$items, false];
                }

                $items[] = $item;
            }

            $next = $page['next'] ?? null;

            if (! is_string($next) || $next === '') {
                return [$items, true];
            }

            $page = $next;
        }

        return [$items, false];
    }

    private static function fetch(string $url): ?array
    {
        $body = ActivityPubFetchService::get($url);
        $data = is_string($body) ? json_decode($body, true) : null;

        return is_array($data) && ! array_is_list($data) ? $data : null;
    }

    private static function targetConversation(array $payload): ?GatedConversation
    {
        $target = ReplyRequestValidator::url(is_array($payload['target'] ?? null) ? ($payload['target']['id'] ?? null) : ($payload['target'] ?? null));

        return $target ? GatedConversation::query()->where('container_url', $target)->first() : null;
    }

    private static function owner(GatedConversation $conversation, array $payload, mixed $signer): ?Profile
    {
        if (! $signer instanceof Profile || (int) $conversation->profile_id !== (int) $signer->id || $signer->domain === null) {
            return null;
        }

        return ($payload['actor'] ?? null) === $signer->remote_url ? $signer : null;
    }

    private static function remoteContext(GatedComment $gated): ?array
    {
        if (! GatedFederationService::enabled()) {
            return null;
        }

        $conversation = GatedConversation::query()->find($gated->conversation_id);
        $root = $conversation && ! $conversation->isLocal() ? Status::query()->find($conversation->status_id) : null;
        $owner = $root ? Profile::query()->find($conversation->profile_id) : null;

        if (! $root || ! $root->object_url || ! $owner || $owner->domain === null) {
            return null;
        }

        return [$conversation, $root, $owner];
    }

    private static function requestId(mixed $url): ?int
    {
        if (! is_string($url) || strlen($url) > ReplyRequestValidator::MAX_URL || ! Helpers::isLocalDomain(ReplyRequestValidator::host($url))) {
            return null;
        }

        $fragment = parse_url($url, PHP_URL_FRAGMENT);

        return is_string($fragment) && preg_match('#^gated/requests/(\d+)$#', $fragment, $match) ? (int) $match[1] : null;
    }

    private static function time(mixed $value): ?CarbonInterface
    {
        if (! is_string($value) || ! Helpers::validateTimestamp($value)) {
            return null;
        }

        return Carbon::parse($value)->utc();
    }
}
