<?php

namespace App\Services;

use App\Models\Collection;
use App\Models\DmMessage;
use App\Models\Group;
use App\Models\LinkPreview;
use App\Models\LinkPreviewUsage;
use App\Models\User;
use App\Services\Federation\FederationPolicy;
use App\Services\Groups\GroupApiService;
use App\Services\LinkPreviews\LinkPreviewService;
use App\Util\ActivityPub\Helpers;

class DirectMessageLinkService
{
    public function __construct(protected LinkPreviewService $previews) {}

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    public function decorate(array $messages, User $viewer): array
    {
        $usages = $this->previews->usages(LinkPreviewUsage::DM_MESSAGE, array_values(array_map(fn (array $message) => (int) $message['id'], $messages)));

        return array_map(function (array $message) use ($usages, $viewer) {
            $message['cards'] = $this->cards($message, $usages->get((int) $message['id']) ?? collect(), $viewer);

            return $message;
        }, $messages);
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  iterable<LinkPreviewUsage>  $usages
     * @return list<array{url: string, type: string, data: array<string, mixed>|null}>
     */
    public function cards(array $message, iterable $usages, User $viewer): array
    {
        $meta = is_array($message['meta'] ?? null) ? $message['meta'] : [];

        if (($meta['link_preview'] ?? true) === false) {
            return [];
        }

        $urls = $this->previews->urls(is_string($message['text'] ?? null) ? $message['text'] : null);
        $cards = [];

        foreach ($usages as $usage) {
            $url = $urls[$usage->position] ?? null;
            $card = $url && $usage->preview ? $this->fromPreview($usage->preview, $url, $viewer) : null;

            if ($card) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    /**
     * @return array{url: string, type: string, data: array<string, mixed>|null}|null
     */
    public function fromPreview(LinkPreview $preview, string $url, User $viewer): ?array
    {
        if (! $preview->isReady()) {
            return null;
        }

        if ($preview->kind === LinkPreview::LINK) {
            return $this->previews->blockedFor($preview, (int) $viewer->profile_id)
                ? null
                : ['url' => $url, 'type' => LinkPreview::LINK, 'data' => $preview->toCard()];
        }

        if (! $preview->isObject() || ! $preview->object_id) {
            return null;
        }

        $ref = ['url' => $url, 'type' => (string) $preview->kind, 'id' => (string) $preview->object_id];

        return $this->card($preview->parent_id ? $ref + ['group_id' => (string) $preview->parent_id] : $ref, $viewer);
    }

    /**
     * @param  array{url: string, type: string, id: string, group_id?: string}  $ref
     * @return array{url: string, type: string, data: array<string, mixed>|null}
     */
    public function card(array $ref, User $viewer): array
    {
        $pid = (int) $viewer->profile_id;
        $type = $ref['type'];

        $data = match ($type) {
            'status' => $this->status($ref['id'], $pid),
            'group' => $this->group($ref['id'], $pid),
            'group_post' => $this->groupPost($ref['group_id'] ?? '', $ref['id'], $pid),
            'collection' => $this->collection($ref['id'], $viewer),
            'starter_kit' => $this->kit($ref['id'], $pid),
            'account' => $this->account($ref['id'], $pid),
            default => null,
        };

        if ($type === 'group_post' && $data !== null && $data['post'] === null) {
            return ['url' => $ref['url'], 'type' => 'group', 'data' => $data['group']];
        }

        return ['url' => $ref['url'], 'type' => $type, 'data' => $data];
    }

    /**
     * @return array{card: array{url: string, type: string, data: array<string, mixed>|null}|null, pending: bool}
     */
    public function preview(string $url, User $viewer): array
    {
        $ref = $this->previews->localRef($url);

        if ($ref) {
            return ['card' => $this->card(['url' => $url] + $ref, $viewer), 'pending' => false];
        }

        if ($this->previews->isLocal($url) || UserRoleService::denies($viewer, 'can-view-discover')) {
            return ['card' => null, 'pending' => false];
        }

        $preview = $this->previews->remember($url);

        if (! $preview) {
            return ['card' => null, 'pending' => false];
        }

        $this->previews->queue($preview, (int) $viewer->profile_id);

        return [
            'card' => $this->fromPreview($preview, $url, $viewer),
            'pending' => $preview->state === LinkPreview::PENDING,
        ];
    }

    public function queue(DmMessage $message): void
    {
        $meta = is_array($message->meta) ? $message->meta : [];

        if (($meta['link_preview'] ?? true) === false || ! $message->body) {
            return;
        }

        $sender = User::query()->where('profile_id', $message->profile_id)->first();
        $fetch = $sender !== null && ! UserRoleService::denies($sender, 'can-view-discover');

        $this->previews->attach(LinkPreviewUsage::DM_MESSAGE, (int) $message->id, $message->body, (int) $message->profile_id, $fetch);
    }

    protected function hidden(int $author, int $pid): bool
    {
        if ($author === $pid) {
            return false;
        }

        return in_array($author, array_map('intval', UserFilterService::blocks($pid)), true)
            || in_array($pid, array_map('intval', UserFilterService::blocks($author)), true);
    }

    /**
     * @param  array<string, mixed>|null  $account
     */
    protected function blockedDomain(?array $account, int $pid): bool
    {
        $host = is_array($account) && ! empty($account['url']) ? strtolower((string) parse_url($account['url'], PHP_URL_HOST)) : '';

        if ($host === '' || Helpers::isAppDomain($host)) {
            return false;
        }

        return ! FederationPolicy::allows($host)
            || in_array($host, (array) UserFilterService::domainBlocks($pid), true);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function status(string $id, int $pid): ?array
    {
        $status = StatusService::get($id, false);

        if (! is_array($status) || ! isset($status['account']['id'], $status['visibility'])) {
            return null;
        }

        $author = (int) $status['account']['id'];

        if ($this->hidden($author, $pid) || $this->blockedDomain($status['account'], $pid)) {
            return null;
        }

        if ($status['visibility'] === 'private') {
            return $author === $pid || FollowerService::follows((string) $pid, (string) $author) ? $status : null;
        }

        return in_array($status['visibility'], ['public', 'unlisted'], true) ? $status : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function group(string $id, int $pid): ?array
    {
        if (! GroupService::enabled() || GroupService::isBlocked($id, $pid)) {
            return null;
        }

        return GroupApiService::groups([$id], $pid)[0] ?? null;
    }

    /**
     * @return array{group: array<string, mixed>, post: array<string, mixed>|null}|null
     */
    protected function groupPost(string $gid, string $id, int $pid): ?array
    {
        $group = $this->group($gid, $pid);
        $model = $group ? Group::query()->whereNull('status')->find($gid) : null;

        if (! $group || ! $model) {
            return null;
        }

        $open = ! $model->is_private || GroupService::isMember($gid, $pid);
        $post = $open ? GroupApiService::post($gid, $id, $pid) : null;

        if ($post && $this->hidden((int) ($post['account']['id'] ?? 0), $pid)) {
            $post = null;
        }

        return ['group' => $group, 'post' => $post];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function collection(string $id, User $viewer): ?array
    {
        $collection = Collection::query()->find($id);

        if (! $collection || ! CollectionService::canView($collection, $viewer)) {
            return null;
        }

        $item = CollectionService::toApi($collection, (int) $viewer->profile_id);

        if (! $item) {
            return null;
        }

        $item['previews'] = CollectionService::covers($collection, 4);

        return $item;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function kit(string $id, int $pid): ?array
    {
        $kit = StarterKitService::find($id);

        if (! $kit || ! StarterKitService::canView($kit, $pid)) {
            return null;
        }

        return [
            ...StarterKitService::summary($kit, $pid),
            'account' => AccountService::get($kit->profile_id, true),
            'sync' => null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function account(string $id, int $pid): ?array
    {
        $account = AccountService::get($id, true);

        if (! is_array($account) || $this->hidden((int) $id, $pid) || $this->blockedDomain($account, $pid)) {
            return null;
        }

        $relationship = (int) $id === $pid ? null : RelationshipService::get($pid, (int) $id);

        return [
            ...$account,
            'relationship' => is_array($relationship)
                ? ['following' => (bool) ($relationship['following'] ?? false), 'requested' => (bool) ($relationship['requested'] ?? false)]
                : null,
        ];
    }
}
