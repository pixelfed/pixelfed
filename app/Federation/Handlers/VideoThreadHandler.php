<?php

namespace App\Federation\Handlers;

use App\Jobs\Federation\ConfirmForwardedDelete;
use App\Jobs\Federation\FetchForwardedComment;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Models\Profile;
use App\Models\RemoteVideo;
use App\Services\ActorKeyService;
use App\Services\Federation\FederationPolicy;
use App\Services\ReplyApprovalService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\HttpSignature;

class VideoThreadHandler
{
    public const SIGNATURE_MAX_AGE = 86400;

    public static function forwarded(mixed $headers, mixed $payload, string $body, string $inboxPath): bool
    {
        if (! is_array($headers) || ! is_array($payload)) {
            return false;
        }

        $sender = fn (RemoteVideo $video) => self::sender($video, $headers, $body, $inboxPath);

        return match ($payload['type'] ?? null) {
            'Create' => self::comment($payload, $sender),
            'Delete' => self::removal($payload, $sender),
            default => false,
        };
    }

    private static function comment(array $payload, callable $sender): bool
    {
        $object = $payload['object'] ?? null;

        if (! is_array($object) || ($object['type'] ?? null) !== 'Note') {
            return false;
        }

        $id = self::id($object);
        $parentId = self::id($object['inReplyTo'] ?? null);

        if ($id === null || $parentId === null || Helpers::isLocalDomain(self::host($id))) {
            return false;
        }

        $parent = Helpers::findExistingStatus($parentId);
        $video = $parent ? ReplyApprovalService::videoRoot((int) $parent->id) : null;

        if (! $video || ! $sender($video)) {
            return false;
        }

        if (! Helpers::findExistingStatus($id)) {
            FetchForwardedComment::dispatch($id)->onQueue('shared');
        }

        return true;
    }

    private static function removal(array $payload, callable $sender): bool
    {
        $id = self::id($payload['object'] ?? null);
        $comment = $id !== null ? Helpers::findExistingStatus($id) : null;

        if (! $comment || ! $comment->uri || ! $comment->in_reply_to_id) {
            return false;
        }

        $video = ReplyApprovalService::videoRoot((int) $comment->in_reply_to_id);
        $signer = $video ? $sender($video) : null;

        if (! $signer) {
            return false;
        }

        $actor = self::id($payload['actor'] ?? null);

        if ((int) $signer->id === (int) $video->profile_id && $actor === $signer->remote_url) {
            RemoteStatusDelete::dispatch($comment)->onQueue('high');

            return true;
        }

        if ($actor !== null && $actor === $comment->profile?->remote_url) {
            ConfirmForwardedDelete::dispatch((int) $comment->id)->onQueue('low');

            return true;
        }

        return false;
    }

    private static function sender(RemoteVideo $video, array $headers, string $body, string $inboxPath): ?Profile
    {
        $domain = strtolower((string) Profile::query()->whereKey($video->profile_id)->value('domain'));
        $signature = HttpSignature::inspect($headers);

        if ($domain === '' || ! $signature || ! HttpSignature::isFresh($signature, $headers, self::SIGNATURE_MAX_AGE)) {
            return null;
        }

        $keyId = Helpers::validateUrl($signature->keyId);

        if (! is_string($keyId) || self::host($keyId) !== $domain || ! FederationPolicy::allows($domain)) {
            return null;
        }

        $signer = ActorKeyService::profileForKeyId($keyId, true) ?? Helpers::profileFetch(explode('#', $keyId, 2)[0]);

        if (! $signer || $signer->status !== null || strtolower((string) $signer->domain) !== $domain) {
            return null;
        }

        $key = ActorKeyService::verificationKey($signer, $keyId);

        $verified = $key && HttpSignature::verifyRequest($key, $signature, $headers, 'post', $inboxPath, $body, [
            'max_age' => self::SIGNATURE_MAX_AGE,
            'skew' => self::SIGNATURE_MAX_AGE,
            'check_expires' => false,
        ]);

        return $verified ? $signer : null;
    }

    private static function id(mixed $value): ?string
    {
        $id = is_array($value) ? ($value['id'] ?? null) : $value;

        return is_string($id) && $id !== '' && strlen($id) <= 2048 && self::host($id) !== '' ? $id : null;
    }

    private static function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }
}
