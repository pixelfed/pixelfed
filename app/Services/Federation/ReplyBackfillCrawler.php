<?php

namespace App\Services\Federation;

use App\Models\Status;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Util\ActivityPub\Helpers;

class ReplyBackfillCrawler
{
    public const OBJECT_TYPES = ['Note', 'Question'];

    private const COLLECTION_TYPES = ['Collection', 'OrderedCollection', 'CollectionPage', 'OrderedCollectionPage'];

    private const DEADLINE = 240;

    private const PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    private int $items;

    private int $pages;

    private int $found = 0;

    private float $deadline;

    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(private Status $root)
    {
        $this->items = max(1, (int) config('federation.activitypub.backfill.max_items'));
        $this->pages = max(1, (int) config('federation.activitypub.backfill.max_pages'));
        $this->deadline = microtime(true) + self::DEADLINE;
    }

    public function run(): int
    {
        $id = ReplyBackfillService::objectId($this->root);
        $object = $id ? $this->fetch($id, false, true) : null;

        if ($id === null || $object === null || self::id($object) !== $id) {
            return 0;
        }

        $this->seen[$id] = true;

        if (RemoteVideoService::isVideoObject($object)) {
            $this->fromComments($object, $id);

            return $this->found;
        }

        $context = self::id($object['context'] ?? null);

        if ($context !== null && $this->fromContext($context, $id)) {
            return $this->found;
        }

        $this->fromReplies($object, $id, (int) $this->root->id);

        return $this->found;
    }

    private function fromComments(array $object, string $rootId): void
    {
        $known = [$rootId => true];
        $waiting = [];

        foreach ($this->collection($object['comments'] ?? null, $rootId) as [$item]) {
            $id = self::id($item);

            if ($id === null || isset($this->seen[$id])) {
                continue;
            }

            $this->seen[$id] = true;

            if (self::isLocal($id) || Helpers::findExistingStatus($id)) {
                $known[$id] = true;
            } elseif (! $this->budget()) {
                return;
            } else {
                $comment = $this->fetch($id, false);

                if (self::isReply($comment, $id)) {
                    $waiting[$id] = (string) self::id($comment['inReplyTo']);
                }
            }

            $this->settle($waiting, $known);
        }
    }

    private function settle(array &$waiting, array &$known): void
    {
        do {
            $ready = array_filter($waiting, fn (string $parent) => isset($known[$parent]));

            foreach (array_keys($ready) as $id) {
                unset($waiting[$id]);

                if ($this->store($id)) {
                    $known[$id] = true;
                }
            }
        } while ($ready !== []);
    }

    private function fromContext(string $url, string $rootId): bool
    {
        $page = $this->fetch($url, true);
        $pageId = $page !== null ? self::id($page) : null;

        if ($pageId === null || ! in_array($page['type'] ?? null, self::COLLECTION_TYPES, true) || self::host($pageId) !== self::host($url)) {
            return false;
        }

        $known = [$rootId => true];
        $listed = false;

        foreach ($this->walk($page, $pageId) as $item) {
            $listed = true;
            $id = self::id(self::unwrap($item));

            if ($id === null || isset($this->seen[$id])) {
                continue;
            }

            $this->seen[$id] = true;

            if (self::isLocal($id) || Helpers::findExistingStatus($id)) {
                $known[$id] = true;

                continue;
            }

            if (! $this->budget()) {
                break;
            }

            $object = $this->fetch($id, false);

            if (! self::isReply($object, $id)) {
                continue;
            }

            $parent = self::id($object['inReplyTo'] ?? null);

            if (! isset($known[(string) $parent]) && ! in_array(self::id($object['context'] ?? null), [$url, $pageId], true)) {
                continue;
            }

            if ($this->store($id)) {
                $known[$id] = true;
            }
        }

        return $listed;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function fromReplies(array $object, string $id, int $statusId): void
    {
        $queue = [[$object['replies'] ?? null, $id, $statusId]];

        while ($queue !== [] && $this->budget()) {
            [$replies, $parentId, $parentStatusId] = array_shift($queue);

            foreach ($this->collection($replies, $parentId) as [$item, $host]) {
                if (! $this->budget()) {
                    return;
                }

                $child = $this->reply($item, $host, $parentId, $parentStatusId);

                if ($child !== null) {
                    $queue[] = [$child[1]['replies'] ?? null, $child[0], $child[2]];
                }
            }
        }
    }

    /**
     * @return array{0: string, 1: array<string, mixed>, 2: int}|null
     */
    private function reply(mixed $item, string $host, string $parentId, int $parentStatusId): ?array
    {
        $id = self::id($item);

        if ($id === null || isset($this->seen[$id]) || self::isLocal($id)) {
            return null;
        }

        $this->seen[$id] = true;
        $existing = Helpers::findExistingStatus($id);
        $object = $existing && is_array($item) && self::host($id) === $host ? $item : $this->fetch($id, false);

        if (! self::isReply($object, $id)) {
            return null;
        }

        $parent = self::id($object['inReplyTo'] ?? null);

        if ($parent !== $parentId && (int) Helpers::findExistingStatus((string) $parent)?->id !== $parentStatusId) {
            return null;
        }

        $status = $existing ?: $this->store($id);

        return $status ? [$id, $object, (int) $status->id] : null;
    }

    private function store(string $id): ?Status
    {
        try {
            $status = Helpers::statusFirstOrFetch($id);
        } catch (\Throwable) {
            return null;
        }

        if ($status && $status->wasRecentlyCreated) {
            $this->found++;
        }

        return $status;
    }

    /**
     * @return \Generator<int, array{0: mixed, 1: string}>
     */
    private function collection(mixed $replies, string $parentId): \Generator
    {
        $url = self::id($replies);
        $host = self::host($parentId);

        if ($url === null || $host === null || self::host($url) !== $host) {
            return;
        }

        $page = is_array($replies) && (isset($replies['first']) || isset($replies['items']) || isset($replies['orderedItems']))
            ? $replies
            : $this->fetch($url, true);

        if ($page === null) {
            return;
        }

        foreach ($this->walk($page, $url) as $item) {
            yield [$item, $host];
        }
    }

    /**
     * @param  array<string, mixed>  $page
     * @return \Generator<int, mixed>
     */
    private function walk(array $page, string $url): \Generator
    {
        $host = self::host($url);
        $visited = [$url => true];
        $top = true;

        while (true) {
            $items = $page['orderedItems'] ?? $page['items'] ?? [];

            if (is_array($items)) {
                foreach (array_is_list($items) ? $items : [$items] as $item) {
                    yield $item;
                }
            }

            $next = $top && isset($page['first']) ? $page['first'] : ($page['next'] ?? null);
            $top = false;
            $pageId = self::id($page);

            if ($pageId !== null) {
                $visited[$pageId] = true;
            }

            if (is_array($next)) {
                $nextId = self::id($next);

                if ($nextId !== null && isset($visited[$nextId])) {
                    return;
                }

                $page = $next;

                continue;
            }

            if (! is_string($next) || isset($visited[$next]) || self::host($next) !== $host) {
                return;
            }

            $visited[$next] = true;
            $fetched = $this->fetch($next, true);

            if ($fetched === null) {
                return;
            }

            $page = $fetched;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetch(string $url, bool $page, bool $fresh = false): ?array
    {
        if (microtime(true) > $this->deadline) {
            return null;
        }

        if ($page) {
            if ($this->pages <= 0) {
                return null;
            }

            $this->pages--;
        } else {
            $this->items--;
        }

        try {
            $res = Helpers::fetchFromUrl($url, $page || $fresh);
        } catch (\Throwable) {
            return null;
        }

        return is_array($res) ? $res : null;
    }

    private function budget(): bool
    {
        return $this->items > 0 && microtime(true) <= $this->deadline;
    }

    /**
     * @param  array<string, mixed>|null  $object
     *
     * @phpstan-assert-if-true array<string, mixed> $object
     */
    private static function isReply(?array $object, string $id): bool
    {
        if ($object === null || self::id($object) !== $id || ! in_array($object['type'] ?? null, self::OBJECT_TYPES, true)) {
            return false;
        }

        if (self::id($object['inReplyTo'] ?? null) === null) {
            return false;
        }

        foreach (['to', 'cc'] as $field) {
            $audience = $object[$field] ?? [];

            if (in_array(self::PUBLIC, is_array($audience) ? $audience : [$audience], true)) {
                return true;
            }
        }

        return false;
    }

    private static function unwrap(mixed $item): mixed
    {
        if (is_array($item) && in_array($item['type'] ?? null, ['Create', 'Update'], true)) {
            return $item['object'] ?? null;
        }

        return $item;
    }

    private static function id(mixed $value): ?string
    {
        if (is_array($value) && array_is_list($value)) {
            $value = $value[0] ?? null;
        }

        if (is_array($value)) {
            $value = $value['id'] ?? $value['href'] ?? null;
        }

        if (! is_string($value) || ! str_starts_with($value, 'https://') || strlen($value) > 2048) {
            return null;
        }

        return $value;
    }

    private static function host(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    private static function isLocal(string $url): bool
    {
        return Helpers::isLocalDomain(self::host($url));
    }
}
