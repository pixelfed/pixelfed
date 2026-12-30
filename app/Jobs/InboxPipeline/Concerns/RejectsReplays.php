<?php

namespace App\Jobs\InboxPipeline\Concerns;

use App\Util\ActivityPub\HttpSignature;
use Illuminate\Support\Facades\Cache;

trait RejectsReplays
{
    protected static function isReplay(array $headers, string $body): bool
    {
        $signature = HttpSignature::inspect($headers);
        $signedAt = $signature ? HttpSignature::signedAt($signature, $headers) : null;

        if ($signedAt === null) {
            return true;
        }

        $key = 'pf:ap:inbox:replay:'.hash('sha256', implode("\n", [$signature->keyId, $signedAt, $body]));
        $ttl = max(60, $signedAt + self::SIGNATURE_MAX_AGE - now()->getTimestamp() + 60);

        return ! Cache::add($key, 1, $ttl);
    }
}
