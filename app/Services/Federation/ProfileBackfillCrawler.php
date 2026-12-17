<?php

namespace App\Services\Federation;

use App\Models\Profile;
use App\Models\Status;
use App\Util\ActivityPub\Helpers;

class ProfileBackfillCrawler
{
    public const OBJECT_TYPES = ['Note', 'Question', 'Video'];

    private const COLLECTION_TYPES = ['Collection', 'OrderedCollection', 'CollectionPage', 'OrderedCollectionPage'];

    private const PUBLIC = ['https://www.w3.org/ns/activitystreams#Public', 'as:Public', 'Public'];

    private const DEADLINE = 240;

    private const SCAN_FACTOR = 3;

    private int $limit;

    private int $pages;

    private int $fetches;

    private int $found = 0;

    private float $deadline;

    private string $host;

    private string $actor;

    public function __construct(private Profile $profile, private ?\Closure $fetcher = null)
    {
        $this->limit = min(40, max(1, (int) config('federation.activitypub.profile_backfill.max_items')));
        $this->pages = min(10, max(1, (int) config('federation.activitypub.profile_backfill.max_pages')));
        $this->fetches = $this->limit;
        $this->deadline = microtime(true) + self::DEADLINE;
        $this->host = (string) ProfileBackfillService::host($profile);
        $this->actor = (string) $profile->remote_url;
    }

    public function run(): int
    {
        $url = ProfileBackfillService::outboxUrl($this->profile);

        if ($url === null || $this->host === '' || $this->actor === '') {
            return 0;
        }

        $outbox = $this->page($url);

        if ($outbox === null) {
            return 0;
        }

        $ids = $this->candidates($outbox);

        BackfillIds::during(function () use ($ids) {
            foreach ($ids as $id) {
                if (! $this->budget()) {
                    break;
                }

                if (self::isLocal($id) || Helpers::findExistingStatus($id)) {
                    continue;
                }

                $this->fetches--;
                $object = $this->fetch($id);

                if ($this->original($object, $id)) {
                    $this->store($id);
                }
            }
        });

        return $this->found;
    }

    public function candidates(array $outbox): array
    {
        $first = $this->first($outbox);

        if ($first === null) {
            return [];
        }

        $pages = self::ascending(self::items($first)) ? $this->newestPages($outbox, $first) : $this->forward($first);
        $scan = $this->limit * self::SCAN_FACTOR;
        $ids = [];

        foreach ($pages as $items) {
            foreach ($items as $item) {
                $scan--;
                $id = $this->candidate($item);

                if ($id !== null && ! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }

                if (count($ids) >= $this->limit || $scan <= 0) {
                    return $ids;
                }
            }
        }

        return $ids;
    }

    private function first(array $outbox): ?array
    {
        if (isset($outbox['orderedItems']) || isset($outbox['items'])) {
            return $outbox;
        }

        $first = $outbox['first'] ?? null;

        if (is_array($first) && ! array_is_list($first)) {
            return isset($first['orderedItems']) || isset($first['items']) ? $first : $this->page(self::id($first));
        }

        return $this->page(self::id($first));
    }

    private function forward(array $first): \Generator
    {
        $page = $first;
        $visited = [];

        while ($page !== null) {
            yield self::items($page);

            $id = self::id($page);

            if ($id !== null) {
                $visited[$id] = true;
            }

            $next = $page['next'] ?? null;
            $nextId = self::id($next);

            if ($nextId === null || isset($visited[$nextId])) {
                return;
            }

            $page = is_array($next) && ! array_is_list($next) && (isset($next['orderedItems']) || isset($next['items']))
                ? $next
                : $this->page($nextId);
        }
    }

    private function newestPages(array $outbox, array $first): \Generator
    {
        $last = self::id($outbox['last'] ?? null) ?? $this->lastPageUrl($outbox, $first);

        if ($last === null) {
            yield array_reverse(self::items($first));

            return;
        }

        $page = $this->page($last);
        $current = $last;
        $visited = [];

        while ($page !== null) {
            yield array_reverse(self::items($page));

            $current = self::id($page) ?? $current;
            $visited[$current] = true;
            $prev = self::id($page['prev'] ?? null) ?? self::shiftPage($current, -1);

            if ($prev === null || isset($visited[$prev])) {
                return;
            }

            $page = $this->page($prev);
        }
    }

    private function lastPageUrl(array $outbox, array $first): ?string
    {
        $firstId = self::id($outbox['first'] ?? null) ?? self::id($first);
        $size = count(self::items($first));
        $total = (int) ($outbox['totalItems'] ?? 0);

        if ($firstId === null || $size === 0 || $total <= $size) {
            return null;
        }

        return self::shiftPage($firstId, (int) ceil($total / $size) - 1);
    }

    private static function shiftPage(?string $url, int $by): ?string
    {
        if ($url === null || ! preg_match('/([?&]page=)(\d+)(?=&|$)/', $url, $match)) {
            return null;
        }

        $number = (int) $match[2] + $by;

        if ($number < 1) {
            return null;
        }

        return (string) preg_replace('/([?&]page=)\d+(?=&|$)/', '${1}'.$number, $url, 1);
    }

    private function candidate(mixed $item): ?string
    {
        if (! is_array($item) || array_is_list($item)) {
            return null;
        }

        $type = $item['type'] ?? null;

        if ($type === 'Create') {
            if (self::id($item['actor'] ?? null) !== null && self::id($item['actor']) !== $this->actor) {
                return null;
            }

            $object = $item['object'] ?? null;
        } elseif (in_array($type, self::OBJECT_TYPES, true)) {
            $object = $item;
        } else {
            return null;
        }

        $id = self::id($object);

        if ($id === null || self::host($id) !== $this->host) {
            return null;
        }

        if (is_array($object) && ! array_is_list($object)) {
            if (isset($object['type']) && ! in_array($object['type'], self::OBJECT_TYPES, true)) {
                return null;
            }

            if (self::id($object['inReplyTo'] ?? null) !== null) {
                return null;
            }

            if ((isset($object['to']) || isset($object['cc'])) && ! self::isPublic($object)) {
                return null;
            }
        }

        return $id;
    }

    private function original(?array $object, string $id): bool
    {
        if ($object === null || self::id($object) !== $id || ! in_array($object['type'] ?? null, self::OBJECT_TYPES, true)) {
            return false;
        }

        if (self::id($object['inReplyTo'] ?? null) !== null || ! self::isPublic($object)) {
            return false;
        }

        return in_array($this->actor, self::ids($object['attributedTo'] ?? null), true);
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

    private function page(?string $url): ?array
    {
        if ($url === null || self::host($url) !== $this->host || $this->pages <= 0) {
            return null;
        }

        $this->pages--;
        $page = $this->fetch($url);

        if ($page === null || ! in_array($page['type'] ?? null, self::COLLECTION_TYPES, true)) {
            return null;
        }

        $id = self::id($page);

        return $id === null || self::host($id) === $this->host ? $page : null;
    }

    private function fetch(string $url): ?array
    {
        if (microtime(true) > $this->deadline) {
            return null;
        }

        try {
            $res = $this->fetcher ? ($this->fetcher)($url) : Helpers::fetchFromUrl($url);
        } catch (\Throwable) {
            return null;
        }

        return is_array($res) ? $res : null;
    }

    private function budget(): bool
    {
        return $this->fetches > 0 && microtime(true) <= $this->deadline;
    }

    private static function items(array $page): array
    {
        $items = $page['orderedItems'] ?? $page['items'] ?? [];

        if (! is_array($items)) {
            return [];
        }

        return array_is_list($items) ? $items : [$items];
    }

    private static function ascending(array $items): bool
    {
        $times = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $published = $item['published'] ?? (is_array($item['object'] ?? null) ? ($item['object']['published'] ?? null) : null);
            $time = is_string($published) ? strtotime($published) : false;

            if ($time !== false) {
                $times[] = $time;
            }
        }

        if (count($times) < 2) {
            return false;
        }

        return end($times) > $times[0];
    }

    private static function isPublic(array $object): bool
    {
        foreach (['to', 'cc'] as $field) {
            $audience = $object[$field] ?? [];

            foreach (is_array($audience) ? $audience : [$audience] as $entry) {
                if (in_array(self::id($entry) ?? $entry, self::PUBLIC, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function ids(mixed $value): array
    {
        $values = is_array($value) && array_is_list($value) ? $value : [$value];
        $ids = [];

        foreach ($values as $entry) {
            $id = self::id($entry);

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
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
