<?php

namespace App\Services\Federation;

use App\Federation\Validators\ReplyRequestValidator;
use Closure;

final class GatedSnapshot
{
    public static function belongsTo(array $collection, string $url, string $root, string $owner): bool
    {
        return ($collection['type'] ?? null) === 'OrderedCollection'
            && ($collection['id'] ?? null) === $url
            && ($collection['attributedTo'] ?? null) === $owner
            && ($collection['gatedPost'] ?? null) === $root
            && ReplyRequestValidator::sameOrigin($url, $root)
            && ReplyRequestValidator::sameOrigin($root, $owner)
            && is_int($collection['conversationSequence'] ?? null)
            && $collection['conversationSequence'] >= 0
            && $collection['conversationSequence'] <= 9007199254740991
            && is_int($collection['totalItems'] ?? null)
            && $collection['totalItems'] >= 0
            && $collection['totalItems'] <= $collection['conversationSequence'];
    }

    public static function read(array $collection, Closure $fetch): ?array
    {
        $base = $collection['id'];
        $total = $collection['totalItems'];
        $sequence = $collection['conversationSequence'];
        $paged = array_key_exists('first', $collection);

        if ($total > GatedRemoteService::SYNC_ITEMS || isset($collection['next']) || ($paged && isset($collection['orderedItems']))) {
            return null;
        }

        $link = $paged ? $collection['first'] : $collection;
        $seen = [];
        $items = [];

        do {
            if ($paged) {
                $url = ReplyRequestValidator::url(is_array($link) ? ($link['id'] ?? null) : $link);

                if (! $url || ! ReplyRequestValidator::sameOrigin($url, $base) || isset($seen[$url]) || count($seen) >= GatedRemoteService::SYNC_PAGES) {
                    return null;
                }

                $seen[$url] = true;
                $page = is_array($link) ? $link : $fetch($url);

                if (
                    ! is_array($page)
                    || ($page['type'] ?? null) !== 'OrderedCollectionPage'
                    || ($page['id'] ?? null) !== $url
                    || ($page['partOf'] ?? null) !== $base
                    || ($page['conversationSequence'] ?? null) !== $sequence
                ) {
                    return null;
                }
            } else {
                $page = $collection;
            }

            $entries = $page['orderedItems'] ?? ($total === 0 ? [] : null);

            if (! is_array($entries) || ! array_is_list($entries) || isset($page['items']) || count($items) + count($entries) > $total) {
                return null;
            }

            foreach ($entries as $entry) {
                $id = is_array($entry) ? ReplyRequestValidator::url($entry['id'] ?? null) : null;

                if (! $id || isset($items[$id])) {
                    return null;
                }

                $items[$id] = $entry;
            }

            $link = $page['next'] ?? null;
        } while ($link !== null);

        return count($items) === $total ? $items : null;
    }

    public static function matchesReceipt(array $receipt, string $url, string $owner, string $root, array $comment): bool
    {
        return ($receipt['id'] ?? null) === $url
            && ReplyRequestValidator::sameOrigin($url, $owner)
            && ($receipt['type'] ?? null) === 'ReplyAuthorization'
            && ($receipt['attributedTo'] ?? null) === $owner
            && ($receipt['interactionTarget'] ?? null) === $root
            && ($receipt['interactingObject'] ?? null) === $comment['id']
            && ($receipt['commentRevision'] ?? null) === $comment['commentRevision']
            && is_int($receipt['conversationSequence'] ?? null)
            && $receipt['conversationSequence'] > 0
            && $receipt['conversationSequence'] <= 9007199254740991
            && is_string($receipt['approvedProofValue'] ?? null)
            && $receipt['approvedProofValue'] === ($comment['proof']['proofValue'] ?? null);
    }
}
