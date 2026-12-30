<?php

namespace App\Federation\Validators;

use App\Services\Federation\GatedFederationService;
use App\Services\GatedConversationService;

class ReplyRequestValidator
{
    public const MAX_URL = 500;

    public static function validate(array $payload): ?array
    {
        $actor = self::url($payload['actor'] ?? null);
        $instrument = $payload['instrument'] ?? null;

        if (($payload['type'] ?? null) !== 'ReplyRequest' || ! $actor
            || ! self::url($payload['object'] ?? null)
            || ! self::activity($payload, $actor)
            || ! is_array($instrument) || ($instrument['commentRevision'] ?? null) !== 1
            || ! self::comment($instrument, $actor)) {
            return null;
        }

        return $payload;
    }

    public static function activity(array $payload, string $actor, ?string $recipient = null): bool
    {
        $id = self::url($payload['id'] ?? null);

        return $id && ($payload['actor'] ?? null) === $actor && self::sameOrigin($id, $actor)
            && ($recipient === null || (
                self::addresses($payload['to'] ?? null) === [$recipient]
                && ! array_intersect(['bto', 'bcc', 'cc', 'audience'], array_keys($payload))
            ));
    }

    public static function comment(array $object, string $actor): bool
    {
        $id = self::url($object['id'] ?? null);
        $revision = $object['commentRevision'] ?? null;

        if (($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE
            || ! $id || ! self::sameOrigin($id, $actor) || ($object['attributedTo'] ?? null) !== $actor
            || ! self::url($object['context'] ?? null) || ! self::url($object['inReplyTo'] ?? null)
            || $object['inReplyTo'] === $id || $object['context'] === $id
            || ! is_int($revision) || $revision < 1 || $revision > 9007199254740991
            || ! self::timestamp($object['published'] ?? null)
            || (($revision > 1 || isset($object['updated'])) && ! self::timestamp($object['updated'] ?? null))
            || ! isset($object['@context'], $object['proof']['proofValue'])
            || array_intersect(['interactionPolicy', 'replyAuthorization', 'bto', 'bcc', 'audience'], array_keys($object))) {
            return false;
        }

        foreach (['content', 'summary'] as $field) {
            if (isset($object[$field]) && ! is_string($object[$field])) {
                return false;
            }
        }

        if (isset($object['url']) && (! is_string($object['url']) || ! self::sameOrigin($object['url'], $actor))) {
            return false;
        }

        $encoded = json_encode($object);

        return self::matchesAudience($object, $object) && is_string($encoded) && strlen($encoded) <= GatedFederationService::MAX_PAYLOAD;
    }

    public static function matchesAudience(array $comment, array $audience): bool
    {
        if (array_intersect(['bto', 'bcc', 'audience'], array_keys($comment))) {
            return false;
        }

        $addressed = false;
        foreach (['to', 'cc'] as $field) {
            $sent = self::addresses(array_key_exists($field, $comment) ? $comment[$field] : []);
            if ($sent === null || $sent !== self::addresses($audience[$field] ?? [])) {
                return false;
            }
            $addressed = $addressed || $sent !== [];
        }

        return $addressed;
    }

    public static function sameSubmission(array $before, array $after): bool
    {
        foreach (['id', 'type', 'attributedTo', 'context', 'inReplyTo', 'published', 'to', 'cc'] as $key) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public static function addresses(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = [$value];
        }

        if (! is_array($value) || ! array_is_list($value)) {
            return null;
        }

        foreach ($value as $item) {
            if (! self::url($item)) {
                return null;
            }
        }

        $value = array_values(array_unique($value));
        sort($value);

        return $value;
    }

    public static function timestamp(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D', $value)) {
            return false;
        }

        $parsed = date_parse($value);

        return ! $parsed['error_count'] && ! $parsed['warning_count'];
    }

    public static function url(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > self::MAX_URL || str_contains($value, '\\')
            || ! filter_var($value, FILTER_VALIDATE_URL) || parse_url($value, PHP_URL_USER) !== null) {
            return null;
        }

        return in_array(parse_url($value, PHP_URL_SCHEME), ['https', 'http'], true) && self::host($value) !== '' ? $value : null;
    }

    public static function sameOrigin(string $left, string $right): bool
    {
        if (! self::url($left) || ! self::url($right)) {
            return false;
        }

        $scheme = parse_url($left, PHP_URL_SCHEME);
        $default = $scheme === 'https' ? 443 : 80;

        return $scheme === parse_url($right, PHP_URL_SCHEME)
            && self::host($left) === self::host($right)
            && (parse_url($left, PHP_URL_PORT) ?? $default) === (parse_url($right, PHP_URL_PORT) ?? $default);
    }

    public static function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }
}
