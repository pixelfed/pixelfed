<?php

namespace App\Federation\Validators;

use App\Services\Federation\GatedFederationService;
use App\Services\GatedConversationService;

class ReplyRequestValidator
{
    public const MAX_URL = 2048;

    public static function validate(array $payload): ?array
    {
        if (($payload['type'] ?? null) !== 'ReplyRequest') {
            return null;
        }

        $id = self::url($payload['id'] ?? null);
        $actor = self::url($payload['actor'] ?? null);
        $object = self::url($payload['object'] ?? null);
        $instrument = $payload['instrument'] ?? null;

        if (! $id || ! $actor || ! $object || ! is_array($instrument) || array_is_list($instrument)) {
            return null;
        }

        if (self::host($id) !== self::host($actor) || ! self::comment($instrument, $actor)) {
            return null;
        }

        return [
            'id' => $id,
            'actor' => $actor,
            'object' => $object,
            'instrument' => $instrument,
        ];
    }

    public static function comment(array $object, string $actor): bool
    {
        if (($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE) {
            return false;
        }

        $id = self::url($object['id'] ?? null);

        if (! $id || self::host($id) !== self::host($actor) || ($object['attributedTo'] ?? null) !== $actor) {
            return false;
        }

        if (! self::url($object['context'] ?? null) || ! self::url($object['inReplyTo'] ?? null)) {
            return false;
        }

        foreach (['content', 'summary', 'published'] as $field) {
            if (isset($object[$field]) && ! is_string($object[$field])) {
                return false;
            }
        }

        if (isset($object['url']) && is_string($object['url']) && self::host($object['url']) !== self::host($actor)) {
            return false;
        }

        foreach (['to', 'cc'] as $field) {
            if (self::addresses($object[$field] ?? []) === null) {
                return false;
            }
        }

        $encoded = json_encode($object);

        return is_string($encoded) && strlen($encoded) <= GatedFederationService::MAX_PAYLOAD;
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
            if (! is_string($item) || strlen($item) > self::MAX_URL) {
                return null;
            }
        }

        $value = array_values(array_unique($value));
        sort($value);

        return $value;
    }

    public static function url(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_URL) {
            return null;
        }

        $scheme = parse_url($value, PHP_URL_SCHEME);

        return in_array($scheme, ['https', 'http'], true) && self::host($value) !== '' ? $value : null;
    }

    public static function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }
}
