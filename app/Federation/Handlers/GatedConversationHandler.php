<?php

namespace App\Federation\Handlers;

use App\Federation\Validators\ReplyRequestValidator;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\GatedProofService;
use App\Services\GatedConversationService;
use App\Services\PostLanguageService;
use App\Services\SanitizeService;
use App\Util\ActivityPub\Helpers;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

        $actor = $signer;
        if (! $actor?->domain || $actor->status !== null || $actor->remote_url !== $request['actor']
            || ! self::withinLimits($actor)) {
            return;
        }

        $root = self::localRoot($request['object']);
        $comment = $request['instrument'];
        if (! $root || ! ReplyRequestValidator::activity($request, $actor->remote_url, $root->profile->permalink())
            || ! self::matches($comment, $root) || ! GatedProofService::verify($comment, $actor)) {
            return;
        }

        DB::transaction(function () use ($request, $actor, $root, $comment) {
            $model = GatedConversation::query()->where('status_id', $root->id)->lockForUpdate()->first();
            if (! $model?->isLocal() || DB::table('gated_submissions')->where(self::key($model, $actor, $comment['id']))->exists()) {
                return;
            }

            $conversation = GatedConversationService::present($model);
            if (GatedConversationService::blocked($conversation, $actor)) {
                return;
            }

            $existing = $model->comments()->where('object_url', $comment['id'])->first();
            if ($existing) {
                if ($existing->isAdmitted() && $existing->profile_id === (int) $actor->id && $existing->request_url === $request['id']
                    && $existing->hasSignedRevision() && $existing->payload['proof']['proofValue'] === $comment['proof']['proofValue']
                    && GatedConversationService::rootVisibleTo($root, (int) $actor->id)) {
                    GatedFederationService::accept($existing);
                }

                return;
            }

            $parent = self::parent($comment['inReplyTo'], $root, $conversation);
            $decision = GatedConversationService::decide($conversation, $actor, $root)['decision'];

            if (! $parent || $decision === GatedConversationService::NO
                || ($decision === GatedConversationService::ASK && ! GatedConversationService::allowsRequest($conversation, $actor))) {
                DB::table('gated_submissions')->insertOrIgnore(self::key($model, $actor, $comment['id']));
                GatedFederationService::reject($request['id'], $root->profile, $actor);

                return;
            }

            $status = self::store($actor, $comment, $parent);
            if ($status) {
                GatedConversationService::record($conversation, $parent, $status, $decision, [
                    'object_url' => $comment['id'],
                    'request_url' => $request['id'],
                    'payload' => $comment,
                    'verified_at' => now(),
                ]);
            }
        });
    }

    public static function update(array $payload, ?Profile $signer): void
    {
        $object = $payload['object'] ?? null;
        if (! $signer?->domain || ! $signer->remote_url || ! is_array($object) || ! self::withinLimits($signer)
            || ! ReplyRequestValidator::comment($object, $signer->remote_url) || $object['commentRevision'] < 2) {
            return;
        }

        $root = self::rootForTarget($object['context']);
        if (! $root || ! ReplyRequestValidator::activity($payload, $signer->remote_url, $root->profile->permalink())
            || ! self::matches($object, $root) || ! GatedProofService::verify($object, $signer)) {
            return;
        }

        self::change($root, $signer, $object['id'], fn ($gated) => GatedConversationService::revise($gated, $object, $payload['id']));
    }

    public static function delete(array $payload, Closure $signer): bool
    {
        $object = $payload['object'] ?? null;
        $id = ReplyRequestValidator::url(is_array($object) ? ($object['id'] ?? null) : $object);
        if (! $id || $id === ($payload['actor'] ?? null)) {
            return false;
        }

        $root = self::rootForTarget($payload['target'] ?? null);
        if (! $root) {
            return Status::query()->where('object_url', $id)->whereScope(GatedConversationService::SCOPE)->exists();
        }

        $actor = $signer();
        if ($actor instanceof Profile && $actor->domain && $actor->remote_url && is_string($object)
            && ReplyRequestValidator::sameOrigin($id, $actor->remote_url)
            && ReplyRequestValidator::activity($payload, $actor->remote_url, $root->profile->permalink())) {
            self::change($root, $actor, $id, fn ($gated) => GatedConversationService::cancel($gated, $actor));
        }

        return true;
    }

    private static function key(GatedConversation $model, Profile $actor, string $id): array
    {
        return ['conversation_id' => $model->id, 'profile_id' => $actor->id, 'object_url' => $id];
    }

    private static function change(Status $root, Profile $actor, string $id, Closure $action): void
    {
        DB::transaction(function () use ($root, $actor, $id, $action) {
            $model = GatedConversation::query()->where('status_id', $root->id)->lockForUpdate()->first();
            if (! $model?->isLocal()) {
                return;
            }

            $gated = $model->comments()->where('object_url', $id)->first();
            if (! $gated) {
                DB::table('gated_submissions')->insertOrIgnore(self::key($model, $actor, $id));
            } elseif ($gated->profile_id === (int) $actor->id && $gated->object_url === $id
                && ($gated->payload['context'] ?? null) === GatedFederationService::containerUrl($root)
                && ($gated->payload['attributedTo'] ?? null) === $actor->remote_url) {
                $action($gated);
            }
        });
    }

    public static function rootForTarget(mixed $target): ?Status
    {
        if (! ReplyRequestValidator::url($target) || ! str_ends_with($target, '/context')) {
            return null;
        }

        $root = self::localRoot(substr($target, 0, -8));

        return $root && GatedFederationService::containerUrl($root) === $target ? $root : null;
    }

    public static function matches(array $comment, Status $root): bool
    {
        return ($comment['context'] ?? null) === GatedFederationService::containerUrl($root)
            && ReplyRequestValidator::matchesAudience($comment, [
                'to' => GatedFederationService::audience($root, 'to'),
                'cc' => GatedFederationService::audience($root, 'cc'),
            ]);
    }

    private static function localRoot(string $url): ?Status
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '' || ! Helpers::isLocalDomain($host)) {
            return null;
        }

        $status = Helpers::findExistingStatus($url);

        if (! $status || ! $status->local || $status->local_only || $status->url() !== $url || $status->in_reply_to_id || $status->reblog_of_id) {
            return null;
        }

        if (! GatedConversationService::isRootScope($status->scope) || ! GatedConversationService::isProtected($status->id)) {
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

        return $gated && $gated->hasSignedRevision() && $gated->object_url === $inReplyTo && $gated->status_id ? Status::query()->find($gated->status_id) : null;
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

    private static function withinLimits(Profile $actor): bool
    {
        $actorKey = 'pf:gated:inbound:actor:'.$actor->id;
        $serverKey = 'pf:gated:inbound:server:'.strtolower((string) $actor->domain);

        if (RateLimiter::tooManyAttempts($actorKey, self::REQUESTS_PER_ACTOR) || RateLimiter::tooManyAttempts($serverKey, self::REQUESTS_PER_SERVER)) {
            return false;
        }

        RateLimiter::increment($actorKey, 3600);
        RateLimiter::increment($serverKey, 3600);

        return true;
    }
}
