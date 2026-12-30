<?php

namespace App\Federation\Handlers;

use App\Models\Profile;
use App\Services\Federation\GatedRemoteService;
use App\Services\GatedConversationService;
use App\Util\ActivityPub\Helpers;
use Closure;

class GatedInboxHandler
{
    public const OBJECT_TYPES = ['Note', 'Question', 'Article', 'Page', 'Image', 'Video'];

    public const MAX_URL = 2048;

    public static function process(array $payload, ?Closure $signer = null): bool
    {
        $object = $payload['object'] ?? null;

        $resolve = fn () => self::signer($signer);

        return match ($payload['type'] ?? null) {
            'ReplyRequest' => self::replyRequest($payload, $signer),
            'Create' => self::handlesCreate($payload, $resolve),
            'Update' => self::handlesUpdate($payload, $signer),
            'Delete' => GatedConversationHandler::delete($payload, $resolve),
            'Announce' => self::discardsAnnounce($object),
            'Add' => GatedRemoteService::add($payload, $resolve) || self::discardsRelay($object),
            'Remove' => GatedRemoteService::remove($payload, $resolve) || self::discardsRelay($object),
            'Accept' => GatedRemoteService::answer($payload, $resolve, true),
            'Reject' => GatedRemoteService::answer($payload, $resolve, false),
            default => false,
        };
    }

    private static function handlesCreate(array $payload, Closure $signer): bool
    {
        $object = $payload['object'] ?? null;

        if (! self::discardsCreate($object)) {
            return false;
        }

        if (is_array($object) && ! isset($object['inReplyTo']) && GatedConversationService::isGatedType($object['type'] ?? null)) {
            $profile = $signer();

            if ($profile instanceof Profile) {
                GatedRemoteService::storeRoot($payload, $profile);
            }
        }

        return true;
    }

    private static function replyRequest(array $payload, ?Closure $signer): bool
    {
        GatedConversationHandler::replyRequest($payload, self::signer($signer));

        return true;
    }

    private static function handlesUpdate(array $payload, ?Closure $signer): bool
    {
        $object = $payload['object'] ?? null;

        if (! is_array($object)) {
            return false;
        }

        $type = $object['type'] ?? null;

        if (GatedConversationService::isGatedType($type)) {
            $profile = self::signer($signer);

            if (! GatedRemoteService::updateRoot($payload, $profile)) {
                GatedConversationHandler::update($payload, $profile);
            }

            return true;
        }

        if (array_intersect(self::OBJECT_TYPES, is_array($type) ? $type : [$type]) === []) {
            return false;
        }

        return GatedConversationService::isGatedUrl(self::id($object));
    }

    private static function discardsCreate(mixed $object): bool
    {
        if (! is_array($object)) {
            return false;
        }

        if (GatedConversationService::isGatedType($object['type'] ?? null)) {
            return true;
        }

        return GatedConversationService::isGatedUrl(self::id($object['inReplyTo'] ?? null));
    }

    private static function discardsAnnounce(mixed $object): bool
    {
        $id = self::id($object);

        return $id && GatedConversationService::isComment(Helpers::findExistingStatus($id));
    }

    private static function discardsRelay(mixed $object): bool
    {
        if (is_array($object) && ! array_is_list($object) && GatedConversationService::isGatedType($object['type'] ?? null)) {
            return true;
        }

        return is_string($object) && GatedConversationService::isGatedUrl(self::id($object));
    }

    private static function signer(?Closure $signer): ?Profile
    {
        $profile = $signer ? $signer() : null;

        return $profile instanceof Profile ? $profile : null;
    }

    private static function id(mixed $value): ?string
    {
        if (is_array($value) && array_is_list($value)) {
            $value = $value[0] ?? null;
        }

        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        if (! is_string($value) || strlen($value) > self::MAX_URL) {
            return null;
        }

        $scheme = parse_url($value, PHP_URL_SCHEME);

        return in_array($scheme, ['https', 'http'], true) && parse_url($value, PHP_URL_HOST) ? $value : null;
    }
}
