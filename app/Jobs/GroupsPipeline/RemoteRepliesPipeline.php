<?php

namespace App\Jobs\GroupsPipeline;

use App\Federation\Handlers\GroupContentHandler;
use App\Models\Group;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Services\Groups\GroupDialectService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupRemoteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

class RemoteRepliesPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    const CACHE_KEY = 'pf:groups:replies:';

    const CACHE_TTL = 600;

    const LIMIT = 40;

    const PAGES = 3;

    public $timeout = 120;

    public $tries = 1;

    public $uniqueFor = 600;

    public function __construct(protected int $postId) {}

    public function uniqueId(): string
    {
        return (string) $this->postId;
    }

    public function postId(): int
    {
        return $this->postId;
    }

    public static function queueFor(GroupPost $post): void
    {
        $replies = GroupContentHandler::metadata($post)['replies'] ?? null;

        $local = (bool) Group::query()->whereKey($post->group_id)->value('local');
        $federated = $local ? GroupFederationService::local() : GroupFederationService::remote();

        if (! is_string($replies) || ! $federated || ! Cache::add(self::CACHE_KEY.$post->id, 1, self::CACHE_TTL)) {
            return;
        }

        self::dispatch((int) $post->id)->onQueue('groups');
    }

    public function handle(): void
    {
        $post = GroupPost::query()->find($this->postId);
        $group = $post ? Group::query()->whereNull('status')->find($post->group_id) : null;
        $url = $post ? (GroupContentHandler::metadata($post)['replies'] ?? null) : null;

        if (! $post || ! $group || ! is_string($url) || ! $this->walled($group, $post)) {
            return;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        foreach ($this->items($url, $host) as $item) {
            $this->take($group, $post, $item, $host);
        }
    }

    protected function walled(Group $group, GroupPost $post): bool
    {
        if (! $group->local) {
            return GroupRemoteService::isRemote($group) && GroupDialectService::style($group) === GroupDialectService::WALL;
        }

        $author = Profile::query()->find($post->profile_id);

        return $author !== null && $author->domain !== null && GroupDialectService::ofDomain($author->domain) === GroupDialectService::WALL;
    }

    /**
     * @return array<int, mixed>
     */
    protected function items(string $url, string $host): array
    {
        $items = [];
        $page = GroupRemoteService::fetch($url);

        for ($round = 0; is_array($page) && $round < self::PAGES && count($items) < self::LIMIT; $round++) {
            $chunk = $page['orderedItems'] ?? $page['items'] ?? [];

            if (is_array($chunk)) {
                array_push($items, ...array_values($chunk));
            }

            $next = $page['first'] ?? $page['next'] ?? null;

            if (is_string($next)) {
                $page = strtolower((string) parse_url($next, PHP_URL_HOST)) === $host ? GroupRemoteService::fetch($next) : null;
            } else {
                $page = is_array($next) && $next !== $page ? $next : null;
            }
        }

        return array_slice($items, 0, self::LIMIT);
    }

    protected function take(Group $group, GroupPost $post, mixed $item, string $host): void
    {
        $id = GroupContentHandler::id($item);

        if ($id === null) {
            return;
        }

        $object = is_array($item) && strtolower((string) parse_url($id, PHP_URL_HOST)) === $host ? $item : GroupRemoteService::fetch($id);

        if (! is_array($object) || GroupContentHandler::id($object) !== $id || ! in_array($object['type'] ?? null, GroupContentHandler::OBJECT_TYPES, true)) {
            return;
        }

        if (! $group->local) {
            GroupRemoteService::ingest($group, $object);

            return;
        }

        $reply = GroupContentHandler::id($object['inReplyTo'] ?? null);
        $target = $reply !== null ? GroupRemoteService::locate($group, $reply) : null;
        $author = GroupRemoteService::author($object);

        if (
            ! $target
            || ! $author
            || (int) $target['post']->id !== (int) $post->id
            || $post->comments_disabled
            || GroupContentHandler::find($id) !== null
            || ! GroupFederationService::allows($group, $author, 'comment')
        ) {
            return;
        }

        GroupContentHandler::storeComment($group, $post, $target['comment'], $author, $object);
    }
}
