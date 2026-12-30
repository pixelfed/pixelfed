<?php

namespace App\Util\ActivityPub\Signatures;

use App\Models\Group;
use App\Models\Profile;
use App\Services\ActorKeyService;

final class DeliverySigner
{
    private array $keys = [];

    private array $formats = [];

    public function __construct(private Profile|Group $profile) {}

    public function format(string $url): SignatureFormat
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $this->formats[$host] ??= SignatureNegotiator::preferred($url);
    }

    public function key(SignatureFormat $format): ?SigningKey
    {
        if (! array_key_exists($format->value, $this->keys)) {
            $this->keys[$format->value] = ActorKeyService::signingKey($this->profile, $format);
        }

        return $this->keys[$format->value];
    }
}
