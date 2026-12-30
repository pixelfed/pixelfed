<?php

namespace App\Util\ActivityPub\Validator;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdatePersonValidator
{
    public static function validate($payload)
    {
        if (! is_array($payload)) {
            return false;
        }

        $actor = is_string($payload['actor'] ?? null) ? $payload['actor'] : null;

        $sameHost = function (string $attribute, mixed $value, Closure $fail) use ($actor) {
            self::sameHost($attribute, $value, $fail, $actor);
        };

        $links = function (string $attribute, mixed $value, Closure $fail) use ($actor) {
            $urls = self::links($value);

            if ($urls === null) {
                $fail('The '.$attribute.' is invalid');

                return;
            }

            foreach ($urls as $url) {
                if (! self::sameHost($attribute, $url, $fail, $actor)) {
                    return;
                }
            }
        };

        $collection = function (string $attribute, mixed $value, Closure $fail) use ($actor) {
            self::sameHost($attribute, self::collectionId($value), $fail, $actor);
        };

        $valid = Validator::make($payload, [
            '@context' => 'required',
            'id' => 'required|string|url',
            'type' => [
                'required',
                Rule::in(['Update']),
            ],
            'actor' => 'required|string|url',
            'object' => 'required|array',
            'object.id' => [
                'required',
                'string',
                'url',
                'same:actor',
                $sameHost,
            ],
            'object.type' => [
                'required',
                Rule::in(['Person']),
            ],
            'object.publicKey' => 'required|array',
            'object.publicKey.id' => [
                'required',
                'string',
                'url',
                $sameHost,
            ],
            'object.publicKey.owner' => [
                'required',
                'string',
                'url',
                'same:actor',
                $sameHost,
            ],
            'object.publicKey.publicKeyPem' => 'required|string',
            'object.url' => [
                'required',
                $links,
            ],
            'object.summary' => 'present|string|nullable',
            'object.preferredUsername' => 'required|string',
            'object.name' => 'present|string|nullable',
            'object.inbox' => [
                'required',
                'string',
                'url',
                $sameHost,
            ],
            'object.outbox' => [
                'required',
                $collection,
            ],
            'object.following' => [
                'required',
                $collection,
            ],
            'object.followers' => [
                'required',
                $collection,
            ],
            'object.manuallyApprovesFollowers' => 'required',
            'object.icon' => 'sometimes|nullable',
            'object.icon.type' => 'sometimes|required_with:object.icon.url,object.icon.mediaType|in:Image',
            'object.icon.url' => 'sometimes|required_with:object.icon.type,object.icon.mediaType|url',
            'object.icon.mediaType' => 'sometimes|required_with:object.icon.url,object.icon.type|in:image/jpeg,image/png,image/jpg,image/gif,image/webp',
            'object.endpoints' => 'sometimes',
            'object.endpoints.sharedInbox' => [
                'sometimes',
                'string',
                'url',
                $sameHost,
            ],
        ])->passes();

        return $valid;
    }

    public static function sameHost(string $attribute, mixed $value, Closure $fail, ?string $comparedHost): bool
    {
        $host = is_string($value) && Str::isUrl($value, ['http', 'https']) ? parse_url($value, PHP_URL_HOST) : null;
        $actorHost = is_string($comparedHost) ? parse_url($comparedHost, PHP_URL_HOST) : null;

        if (! is_string($host) || $host === '' || ! is_string($actorHost) || strtolower($host) !== strtolower($actorHost)) {
            $fail('The '.$attribute.' is invalid');

            return false;
        }

        return true;
    }

    public static function links(mixed $value): ?array
    {
        if (is_string($value)) {
            return [$value];
        }

        if (! is_array($value) || $value === []) {
            return null;
        }

        $urls = [];

        foreach (array_is_list($value) ? $value : [$value] as $item) {
            $url = is_array($item) ? ($item['href'] ?? null) : $item;

            if (! is_string($url)) {
                return null;
            }

            $urls[] = $url;
        }

        return $urls;
    }

    public static function collectionId(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return is_string($value) ? $value : null;
    }
}
