<?php

namespace App\Federation\Handlers;

use App\Federation\Validators\ReplyRequestValidator;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Jobs\StatusPipeline\StatusRemoteUpdatePipeline;
use App\Jobs\StatusPipeline\StatusTagsPipeline;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Services\Federation\GatedFederationService;
use App\Services\GatedConversationService;
use App\Services\PostLanguageService;
use App\Services\SanitizeService;
use App\Util\ActivityPub\Helpers;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

class GatedConversationHandler
{
    public const REQUESTS_PER_ACTOR = 30;

    public const REQUESTS_PER_SERVER = 300;

    public static function replyRequest(array $payload, ?Profile $signer): void
    {
        if (! GatedFederationService::enabled()) {
            return;
        }

        $request = ReplyRequestValidator::validate($payload);

        if (! $request) {
            return;
        }

        $actor = Helpers::profileFetch($request['actor']);

        if (! $actor || $actor->domain === null || $actor->status !== null || ! $signer || (int) $signer->id !== (int) $actor->id) {
            return;
        }

        $root = self::localRoot($request['object']);
        $conversation = $root ? GatedConversationService::get($root->id) : null;

        if (! $root || ! $conversation || GatedConversationService::blocked($conversation, $actor) || ! self::withinLimits($actor)) {
            return;
        }

        $comment = $request['instrument'];

        $existing = GatedComment::query()
            ->where('conversation_id', $conversation['id'])
            ->where('object_url', $comment['id'])
            ->first();

        if ($existing) {
            self::answerAgain($existing, $request['id'], $root, $actor);

            return;
        }

        $parent = self::matches($comment, $root) ? self::parent($comment['inReplyTo'], $root, $conversation) : null;
        $decision = $parent ? GatedConversationService::decide($conversation, $actor, $root)['decision'] : GatedConversationService::NO;

        if ($decision === GatedConversationService::ASK && ! GatedConversationService::allowsRequest($conversation, $actor)) {
            $decision = GatedConversationService::NO;
        }

        if ($decision === GatedConversationService::NO) {
            GatedFederationService::reject($request['id'], $root->profile, $actor);

            return;
        }

        $status = self::store($actor, $comment, $parent);

        if (! $status) {
            return;
        }

        $gated = GatedConversationService::record($conversation, $parent, $status, $decision, [
            'object_url' => $comment['id'],
            'request_url' => $request['id'],
            'payload' => $comment,
        ]);

        StatusTagsPipeline::dispatch($comment, $status);

        if ($gated->isAdmitted()) {
            GatedFederationService::accept($gated);
            GatedFederationService::relayAdd($gated, $status);
        }
    }

    public static function update(array $payload, ?Profile $signer): void
    {
        $object = $payload['object'] ?? null;
        $id = is_array($object) ? ReplyRequestValidator::url($object['id'] ?? null) : null;
        $status = $id ? Status::query()->where('object_url', $id)->first() : null;

        if (! $status || ! GatedConversationService::isComment($status) || $status->local) {
            return;
        }

        $gated = GatedComment::query()->where('status_id', $status->id)->first();
        $conversation = $gated ? GatedConversation::query()->find($gated->conversation_id) : null;
        $actor = $gated ? Profile::query()->find($gated->profile_id) : null;

        if (! $gated || ! $conversation || ! $conversation->isLocal() || ! $actor || ! $signer || (int) $signer->id !== (int) $actor->id) {
            return;
        }

        if (! in_array($gated->state, [GatedComment::STATE_PENDING, GatedComment::STATE_ADMITTED], true)) {
            return;
        }

        $root = Status::query()->find($conversation->status_id);

        if (
            ! $root
            || ($payload['actor'] ?? null) !== $actor->remote_url
            || ! ReplyRequestValidator::comment($object, $actor->remote_url)
            || ! self::matches($object, $root)
            || ($object['inReplyTo'] ?? null) !== ($gated->payload['inReplyTo'] ?? null)
        ) {
            return;
        }

        (new StatusRemoteUpdatePipeline($object))->handle();

        $gated->update(['payload' => $object]);

        if ($gated->isAdmitted()) {
            StatusTagsPipeline::dispatch($object, $status->fresh());
            GatedFederationService::relayAdd($gated->fresh());
        }
    }

    public static function delete(array $payload, Closure $signer): bool
    {
        $object = $payload['object'] ?? null;
        $id = ReplyRequestValidator::url(is_array($object) ? ($object['id'] ?? null) : $object);

        if (! $id || $id === ($payload['actor'] ?? null)) {
            return false;
        }

        $status = Status::query()->where('object_url', $id)->first();

        if (! $status || ! GatedConversationService::isComment($status)) {
            return false;
        }

        $gated = GatedComment::query()->where('status_id', $status->id)->first();
        $conversation = $gated ? GatedConversation::query()->find($gated->conversation_id) : null;

        if (! $gated || ! $conversation || ! $conversation->isLocal() || $status->local) {
            return true;
        }

        $profile = $signer();

        if (! $profile instanceof Profile || (int) $profile->id !== (int) $gated->profile_id) {
            return true;
        }

        RemoteStatusDelete::dispatch($status)->onQueue('delete');

        return true;
    }

    public static function matches(array $comment, Status $root): bool
    {
        if (($comment['context'] ?? null) !== GatedFederationService::containerUrl($root)) {
            return false;
        }

        foreach (['to', 'cc'] as $field) {
            $sent = ReplyRequestValidator::addresses($comment[$field] ?? []);

            if ($sent === null || $sent !== ReplyRequestValidator::addresses(GatedFederationService::audience($root, $field))) {
                return false;
            }
        }

        return true;
    }

    private static function localRoot(string $url): ?Status
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '' || ! Helpers::isLocalDomain($host)) {
            return null;
        }

        $status = Helpers::findExistingStatus($url);

        if (! $status || ! $status->local || $status->in_reply_to_id || $status->reblog_of_id) {
            return null;
        }

        if (! in_array($status->scope, GatedConversationService::ROOT_SCOPES, true) || ! GatedConversationService::isProtected($status->id)) {
            return null;
        }

        $owner = $status->profile;

        return $owner && $owner->domain === null && $owner->status === null ? $status : null;
    }

    private static function parent(string $inReplyTo, Status $root, array $conversation): ?Status
    {
        if ($inReplyTo === $root->url()) {
            return $root;
        }

        $gated = GatedComment::query()
            ->where('conversation_id', $conversation['id'])
            ->where('object_url', $inReplyTo)
            ->where('state', GatedComment::STATE_ADMITTED)
            ->first();

        return $gated && $gated->status_id ? Status::query()->find($gated->status_id) : null;
    }

    public static function store(Profile $actor, array $comment, Status $parent): ?Status
    {
        $id = $comment['id'];
        $url = is_string($comment['url'] ?? null) && ReplyRequestValidator::host($comment['url']) === ReplyRequestValidator::host($id) ? $comment['url'] : $id;

        $taken = Status::withTrashed()
            ->where(fn ($query) => $query->where('object_url', $id)->orWhere('uri', $url))
            ->exists();

        if ($taken) {
            return null;
        }

        $sanitize = app(SanitizeService::class);
        $html = $sanitize->html((string) ($comment['content'] ?? ''));
        $sensitive = (bool) ($comment['sensitive'] ?? false) || (bool) $actor->cw;
        $summary = $sensitive && isset($comment['summary']) ? strip_tags($sanitize->html($comment['summary'])) : null;
        $published = isset($comment['published']) && Helpers::validateTimestamp($comment['published'])
            ? Carbon::parse($comment['published'])->utc()
            : now();

        $status = new Status;
        $status->forceFill([
            'profile_id' => $actor->id,
            'uri' => $url,
            'url' => $url,
            'object_url' => $id,
            'caption' => strip_tags($html),
            'rendered' => $html,
            'created_at' => $published,
            'in_reply_to_id' => $parent->id,
            'in_reply_to_profile_id' => $parent->profile_id,
            'local' => false,
            'is_nsfw' => $sensitive,
            'cw_summary' => $summary,
            'scope' => GatedConversationService::SCOPE,
            'visibility' => GatedConversationService::VISIBILITY,
            'type' => 'text',
            'language' => PostLanguageService::fromObject($comment),
        ]);

        try {
            $status->save();
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        Helpers::importNoteAttachment($comment, $status);

        return $status;
    }

    private static function answerAgain(GatedComment $existing, string $requestUrl, Status $root, Profile $actor): void
    {
        if ((int) $existing->profile_id !== (int) $actor->id) {
            return;
        }

        if ($existing->isPending()) {
            return;
        }

        if ($existing->isAdmitted()) {
            if ($existing->request_url !== $requestUrl) {
                $existing->update(['request_url' => $requestUrl]);
            }

            GatedFederationService::accept($existing);

            return;
        }

        GatedFederationService::reject($requestUrl, $root->profile, $actor);
    }

    private static function withinLimits(Profile $actor): bool
    {
        $actorKey = 'pf:gated:inbound:actor:'.$actor->id;
        $serverKey = 'pf:gated:inbound:server:'.strtolower((string) $actor->domain);

        if (RateLimiter::tooManyAttempts($actorKey, self::REQUESTS_PER_ACTOR) || RateLimiter::tooManyAttempts($serverKey, self::REQUESTS_PER_SERVER)) {
            return false;
        }

        RateLimiter::hit($actorKey, 3600);
        RateLimiter::hit($serverKey, 3600);

        return true;
    }
}
