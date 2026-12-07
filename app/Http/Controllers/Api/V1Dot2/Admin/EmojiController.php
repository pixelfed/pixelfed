<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\CustomEmoji;
use App\Models\CustomEmojiCategory;
use App\Models\User;
use App\Services\Admin\StaffService;
use App\Services\ConfigCacheService;
use App\Services\CustomEmojiMaintenanceService;
use App\Services\CustomEmojiStorageService;
use App\Services\SecureMediaFetchService;
use App\Util\Site\Config;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class EmojiController extends AdminApiController
{
    public const FILTERS = ['all', 'hidden', 'remote'];

    public const MIMES = CustomEmojiStorageService::MIMES;

    public const SHORTCODE = '/^:?([a-zA-Z0-9_]{2,60}):?$/';

    private const PER_PAGE = 60;

    private const COPY_LIMIT = 100;

    private const BROWSE_KEY = 'pf:admin:emoji:browse:v1:';

    public const STATS_KEY = 'pf:admin:emoji:stats:v1';

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'emoji');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'category' => 'sometimes|nullable|integer|min:1',
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $filter = $data['filter'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);
        $q = trim(str_replace(':', '', (string) ($data['q'] ?? '')));
        $local = $this->localDomain();

        $query = CustomEmoji::query()
            ->with('category')
            ->when($filter === 'remote', fn ($w) => $w->where('domain', '!=', $local), fn ($w) => $w->where('domain', $local))
            ->when($filter === 'hidden', fn ($w) => $w->where('disabled', true))
            ->when(! empty($data['category']), fn ($w) => $w->where('category_id', $data['category']))
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $w->where(fn ($s) => $s->where('shortcode', 'like', $like)->orWhere('domain', 'like', $like));
            })
            ->orderBy($filter === 'remote' ? 'id' : 'shortcode', $filter === 'remote' ? 'desc' : 'asc');

        $items = $query->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)->get();
        $hasMore = $items->count() > self::PER_PAGE;
        $items = $items->take(self::PER_PAGE);
        $shared = $this->sharedNames($items->all());

        return $this->json([
            'data' => $items->map(fn (CustomEmoji $emoji) => $this->present($emoji, $shared))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => $this->stats(),
            'categories' => $this->categories(),
            'settings' => [
                'enabled' => (bool) config_cache('federation.custom_emoji.enabled'),
                'can_toggle' => StaffService::can($actor, 'settings'),
                'max_size' => CustomEmojiStorageService::ceiling(),
                'types' => array_values(array_unique(self::MIMES)),
                'storage' => CustomEmojiStorageService::settings(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);

        $data = $request->validate([
            'shortcode' => ['required', 'string', 'regex:'.self::SHORTCODE],
            'category' => 'sometimes|nullable|string|max:60',
            'file' => 'required|file|mimes:png,jpg,jpeg,gif,webp|max:'.(int) ceil(CustomEmojiStorageService::intake() / 1024),
            'shrink' => 'sometimes|boolean',
        ], [
            'shortcode.regex' => 'Use 2 to 60 letters, numbers or underscores.',
        ]);

        $shortcode = $this->normalize($data['shortcode']);

        if ($this->taken($shortcode)) {
            return $this->json(['message' => ':'.$shortcode.': is already used here.', 'errors' => ['shortcode' => [':'.$shortcode.': is already used here.']]], 422);
        }

        $shrink = (bool) ($data['shrink'] ?? CustomEmojiStorageService::shrinkUploads());
        $body = (string) $request->file('file')->get();
        $file = $this->prepare($body, $shrink);

        if (is_string($file)) {
            return $this->json(['message' => $file, 'errors' => ['file' => [$file]]], 422);
        }

        $emoji = $this->createFromFile($shortcode, $file, null, $data['category'] ?? null);

        if (! $emoji) {
            return $this->json(['message' => 'The image could not be saved. Try again.'], 500);
        }

        $this->forget($shortcode);
        $this->audit($actor, 'emoji.create', 'emoji', (int) $emoji->id, ['shortcode' => $shortcode]);

        return $this->json($this->present($emoji->load('category')), 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);

        $data = $request->validate([
            'shortcode' => ['sometimes', 'string', 'regex:'.self::SHORTCODE],
            'category' => 'sometimes|nullable|string|max:60',
            'enabled' => 'sometimes|boolean',
        ], [
            'shortcode.regex' => 'Use 2 to 60 letters, numbers or underscores.',
        ]);

        $emoji = CustomEmoji::query()->findOrFail((int) $id);
        $local = $emoji->domain === $this->localDomain();
        $before = trim($emoji->shortcode, ':');

        if (array_key_exists('shortcode', $data)) {
            $shortcode = $this->normalize($data['shortcode']);

            if ($shortcode !== $before) {
                abort_unless($local, 422, 'Emoji from other servers keep their name. Copy it here to rename it.');

                if ($this->taken($shortcode, (int) $emoji->id)) {
                    return $this->json(['message' => ':'.$shortcode.': is already used here.', 'errors' => ['shortcode' => [':'.$shortcode.': is already used here.']]], 422);
                }

                $emoji->shortcode = ':'.$shortcode.':';
            }
        }

        if (array_key_exists('category', $data)) {
            abort_unless($local, 422, 'Only emoji on this server have categories.');
            $emoji->category_id = $this->categoryId($data['category']);
        }

        if (array_key_exists('enabled', $data)) {
            $emoji->disabled = ! $data['enabled'];
        }

        $emoji->save();
        $this->pruneCategories();
        $this->forget($before, trim($emoji->shortcode, ':'));

        if ($emoji->uri) {
            CustomEmoji::forget($before, $emoji->domain);
        }

        $this->audit($actor, 'emoji.update', 'emoji', (int) $emoji->id, [
            'shortcode' => trim($emoji->shortcode, ':'),
            'from' => $before,
            'enabled' => ! $emoji->disabled,
        ]);

        return $this->json($this->present($emoji->load('category')));
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);
        $emoji = CustomEmoji::query()->findOrFail((int) $id);
        $shortcode = trim($emoji->shortcode, ':');

        $this->audit($actor, 'emoji.delete', 'emoji', (int) $emoji->id, ['shortcode' => $shortcode, 'domain' => $emoji->domain]);
        $emoji->delete();
        CustomEmojiStorageService::deleteLater($emoji->disk, $emoji->media_path);
        $this->pruneCategories();
        $this->forget($shortcode);
        CustomEmoji::forget($shortcode, $emoji->uri ? $emoji->domain : null);

        return $this->json(['deleted' => true]);
    }

    public function copy(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);

        $data = $request->validate([
            'shortcode' => ['sometimes', 'nullable', 'string', 'regex:'.self::SHORTCODE],
            'shrink' => 'sometimes|boolean',
        ], [
            'shortcode.regex' => 'Use 2 to 60 letters, numbers or underscores.',
        ]);

        $source = CustomEmoji::query()->findOrFail((int) $id);
        abort_if($source->domain === $this->localDomain(), 422, 'This emoji is already on this server.');

        $shortcode = $this->normalize($data['shortcode'] ?? $source->shortcode);

        if (! preg_match('/^[a-zA-Z0-9_]{2,60}$/', $shortcode)) {
            return $this->json(['message' => 'Pick a name with 2 to 60 letters, numbers or underscores.', 'errors' => ['shortcode' => ['Use 2 to 60 letters, numbers or underscores.']]], 422);
        }

        if ($this->taken($shortcode)) {
            return $this->json(['message' => ':'.$shortcode.': is already used here. Pick another name.', 'errors' => ['shortcode' => [':'.$shortcode.': is already used here.']]], 422);
        }

        $shrink = (bool) ($data['shrink'] ?? CustomEmojiStorageService::shrinkUploads());
        $body = CustomEmojiStorageService::read($source->disk, $source->media_path)
            ?? ($source->image_remote_url ? SecureMediaFetchService::get($source->image_remote_url, $this->fetchLimit($shrink)) : null);

        $emoji = $body ? $this->createFromBytes($shortcode, (string) $body, $source->image_remote_url ?? $source->uri, null, $shrink) : null;

        if (! $emoji instanceof CustomEmoji) {
            return $this->json(['message' => is_string($emoji) ? $emoji : 'The image could not be copied. It may be too large or not a supported type.'], 422);
        }

        $this->audit($actor, 'emoji.copy', 'emoji', (int) $emoji->id, ['shortcode' => $shortcode, 'from' => $source->domain]);

        return $this->json($this->present($emoji->load('category')), 201);
    }

    public function browse(Request $request): JsonResponse
    {
        $this->staff($request, 'emoji', true);

        $data = $request->validate([
            'domain' => 'required|string|max:253',
        ]);

        $domain = $this->cleanDomain($data['domain']);

        if (! $domain) {
            return $this->json(['message' => 'Enter a server name like mastodon.art.'], 422);
        }

        if ($domain === $this->localDomain()) {
            return $this->json(['message' => 'That is this server.'], 422);
        }

        $items = $this->remoteList($domain);

        if ($items === null) {
            return $this->json(['message' => $domain.' did not share an emoji list. It may be down or not support the Mastodon emoji API.'], 422);
        }

        $existing = CustomEmoji::query()
            ->where('domain', $this->localDomain())
            ->pluck('shortcode')
            ->map(fn ($code) => mb_strtolower(trim((string) $code, ':')))
            ->flip();

        return $this->json([
            'domain' => $domain,
            'total' => count($items),
            'data' => array_map(fn ($item) => $item + ['exists' => isset($existing[mb_strtolower($item['shortcode'])])], $items),
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);

        $data = $request->validate([
            'domain' => 'required|string|max:253',
            'shortcodes' => 'required|array|min:1|max:'.self::COPY_LIMIT,
            'shortcodes.*' => 'string|max:100',
            'category' => 'sometimes|nullable|string|max:60',
            'keep_categories' => 'sometimes|boolean',
            'shrink' => 'sometimes|boolean',
        ]);

        $shrink = (bool) ($data['shrink'] ?? CustomEmojiStorageService::shrinkUploads());

        $domain = $this->cleanDomain($data['domain']);
        $items = $domain ? $this->remoteList($domain) : null;

        if ($items === null) {
            return $this->json(['message' => 'The emoji list from that server has expired. Find the emoji again.'], 422);
        }

        $byCode = collect($items)->keyBy('shortcode');
        $added = [];
        $skipped = [];

        foreach (array_unique($data['shortcodes']) as $code) {
            $item = $byCode->get($code);

            if (! $item) {
                $skipped[] = ['shortcode' => $code, 'reason' => 'Not on that server any more.'];

                continue;
            }

            if ($this->taken($item['shortcode'])) {
                $skipped[] = ['shortcode' => $code, 'reason' => 'Already used here.'];

                continue;
            }

            $category = ($data['category'] ?? null) ?: (($data['keep_categories'] ?? true) ? $item['category'] : null);
            $body = SecureMediaFetchService::get($item['url'], $this->fetchLimit($shrink));
            $emoji = $body ? $this->createFromBytes($item['shortcode'], (string) $body, $item['url'], $category, $shrink) : null;

            if (! $emoji instanceof CustomEmoji) {
                $skipped[] = ['shortcode' => $code, 'reason' => is_string($emoji) ? $emoji : 'The image could not be downloaded or is over '.$this->bytes($this->fetchLimit($shrink)).'.'];

                continue;
            }

            $added[] = $emoji->shortcode;
        }

        if ($added) {
            $this->audit($actor, 'emoji.import', null, null, ['domain' => $domain, 'count' => count($added)]);
        }

        return $this->json([
            'added' => count($added),
            'skipped' => array_slice($skipped, 0, 50),
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        $data = $request->validate([
            'enabled' => 'required|boolean',
        ]);

        $before = (bool) config_cache('federation.custom_emoji.enabled');
        ConfigCacheService::put('federation.custom_emoji.enabled', (bool) $data['enabled']);
        Cache::forget('pf:custom_emoji');
        Cache::forget(Config::CACHE_KEY);

        if ($before !== (bool) $data['enabled']) {
            $this->audit($actor, 'settings.custom_emoji', null, null, ['enabled' => (bool) $data['enabled']]);
        }

        return $this->json(['enabled' => (bool) $data['enabled']]);
    }

    public function storage(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'emoji');

        return $this->json($this->storagePayload($actor));
    }

    public function limits(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        $data = $request->validate([
            'limit' => ['required', 'integer', Rule::in(CustomEmojiStorageService::limitOptions())],
            'shrink' => 'required|boolean',
            'shrink_remote' => 'required|boolean',
            'shrink_size' => ['required', 'integer', Rule::in(CustomEmojiStorageService::SHRINK_SIZES)],
            'webp_local' => 'sometimes|boolean',
        ]);

        $before = CustomEmojiStorageService::settings();

        ConfigCacheService::put('federation.custom_emoji.limit', (string) $data['limit']);
        ConfigCacheService::put('federation.custom_emoji.shrink', $data['shrink'] ? '1' : '0');
        ConfigCacheService::put('federation.custom_emoji.shrink_remote', $data['shrink_remote'] ? '1' : '0');
        ConfigCacheService::put('federation.custom_emoji.shrink_size', (string) $data['shrink_size']);

        if (array_key_exists('webp_local', $data)) {
            ConfigCacheService::put('federation.custom_emoji.webp_local', $data['webp_local'] ? '1' : '0');
        }

        $after = CustomEmojiStorageService::settings();
        $changed = array_filter(
            ['limit', 'shrink', 'shrink_remote', 'shrink_size', 'webp_local'],
            fn (string $key) => $before[$key] !== $after[$key]
        );

        if ($changed) {
            $this->audit($actor, 'settings.custom_emoji_limits', null, null, array_intersect_key($after, array_flip($changed)));
        }

        return $this->json($after);
    }

    public function runStorage(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(CustomEmojiMaintenanceService::ACTIONS)],
            'to' => ['required_if:action,move', Rule::in(['cloud', 'local'])],
            'scope' => ['sometimes', Rule::in(['local', 'all', 'remote'])],
            'domains' => 'required_if:action,remove|array|max:200',
            'domains.*' => 'string|max:253',
        ]);

        if ($data['action'] === 'webp' && ! in_array($data['scope'] ?? 'remote', ['remote', 'all'], true)) {
            return $this->json(['message' => 'Pick emoji from other servers or everything.', 'errors' => ['scope' => ['Pick emoji from other servers or everything.']]], 422);
        }

        if (CustomEmojiMaintenanceService::busy()) {
            return $this->json(['message' => 'Another storage job is still running. Try again when it finishes.'], 409);
        }

        $params = match ($data['action']) {
            'move' => ['to' => $data['to'], 'scope' => in_array($data['scope'] ?? 'local', ['local', 'all'], true) ? ($data['scope'] ?? 'local') : 'local'],
            'webp' => ['scope' => $data['scope'] ?? 'remote'],
            'remove' => ['domains' => array_values(array_unique(array_filter(array_map(
                fn ($domain) => is_string($domain) ? $this->cleanDomain($domain) : null,
                $data['domains'] ?? []
            ))))],
            default => [],
        };

        if ($data['action'] === 'move' && $params['to'] === 'cloud' && ! CustomEmojiStorageService::cloudReady()) {
            return $this->json(['message' => 'Turn on cloud storage first.'], 422);
        }

        if ($data['action'] === 'remove' && in_array($this->localDomain(), $params['domains'], true)) {
            return $this->json(['message' => 'Emoji made here are not removed by server.'], 422);
        }

        if ($data['action'] === 'remove' && $params['domains'] === []) {
            return $this->json(['message' => 'Pick at least one server.', 'errors' => ['domains' => ['Pick at least one server.']]], 422);
        }

        Cache::forget(CustomEmojiMaintenanceService::SUMMARY_KEY);
        $run = CustomEmojiMaintenanceService::start($data['action'], $params);
        $this->audit($actor, 'emoji.storage.'.$data['action'], null, null, $params + ['total' => $run['total']]);

        return $this->json($this->storagePayload($actor), 202);
    }

    public function dismissStorage(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);
        CustomEmojiMaintenanceService::dismiss();

        return $this->json($this->storagePayload($actor));
    }

    protected function storagePayload(User $actor): array
    {
        $run = CustomEmojiMaintenanceService::run();

        return [
            'summary' => CustomEmojiMaintenanceService::summary(),
            'run' => $run ? [
                'action' => $run['action'],
                'params' => $run['params'],
                'state' => $run['state'],
                'total' => (int) $run['total'],
                'done' => (int) $run['done'],
                'failed' => (int) $run['failed'],
                'kept' => (int) ($run['kept'] ?? 0),
                'failed_names' => $run['failed_names'],
                'started_at' => $run['started_at'],
                'finished_at' => $run['finished_at'],
                'delete_at' => $run['delete_at'],
            ] : null,
            'settings' => CustomEmojiStorageService::settings(),
            'cloud_ready' => CustomEmojiStorageService::cloudReady(),
            'target' => CustomEmojiStorageService::isCloud(CustomEmojiStorageService::targetDisk()) ? 'cloud' : 'local',
            'can_edit_limits' => StaffService::can($actor, 'settings'),
            'grace_hours' => CustomEmojiStorageService::GRACE_HOURS,
        ];
    }

    /**
     * @param  array<string, array<int, string>>|null  $shared
     */
    protected function present(CustomEmoji $emoji, ?array $shared = null): array
    {
        $local = $emoji->domain === $this->localDomain();
        $source = $local && $emoji->image_remote_url ? parse_url($emoji->image_remote_url, PHP_URL_HOST) : null;
        $shared ??= $this->sharedNames([$emoji]);
        $key = $this->location($emoji);

        return [
            'id' => (string) $emoji->id,
            'shortcode' => trim($emoji->shortcode, ':'),
            'url' => CustomEmojiStorageService::emojiUrl($emoji) ?? $emoji->image_remote_url,
            'local' => $local,
            'domain' => $local ? null : $emoji->domain,
            'enabled' => ! $emoji->disabled,
            'category' => $emoji->category ? ['id' => (string) $emoji->category->id, 'name' => $emoji->category->name] : null,
            'copied_from' => $source ?: null,
            'created_at' => $emoji->created_at?->toJSON(),
            'file' => $emoji->media_path ? [
                'cloud' => CustomEmojiStorageService::isCloud($emoji->disk),
                'size' => $emoji->size,
                'width' => $emoji->width,
                'height' => $emoji->height,
                'original_size' => $emoji->original_size,
                'type' => strtoupper((string) pathinfo((string) $emoji->media_path, PATHINFO_EXTENSION)) ?: null,
                'shared_with' => array_values(array_filter(
                    $key ? ($shared[$key] ?? []) : [],
                    fn (string $name) => $name !== $emoji->shortcode
                )),
            ] : null,
        ];
    }

    /**
     * @param  array<int, CustomEmoji>  $items
     * @return array<string, array<int, string>>
     */
    protected function sharedNames(array $items): array
    {
        $paths = array_values(array_unique(array_filter(array_map(fn (CustomEmoji $emoji) => $emoji->media_path, $items))));

        if ($paths === []) {
            return [];
        }

        $map = [];

        CustomEmoji::query()
            ->whereIn('media_path', $paths)
            ->orderBy('id')
            ->limit(500)
            ->get(['id', 'shortcode', 'disk', 'media_path'])
            ->each(function (CustomEmoji $row) use (&$map) {
                $key = $this->location($row);

                if ($key && count($map[$key] ?? []) < 6) {
                    $map[$key][] = $row->shortcode;
                }
            });

        return array_map(fn (array $names) => array_map(fn (string $name) => trim($name, ':'), $names), $map);
    }

    protected function location(CustomEmoji $emoji): ?string
    {
        return $emoji->media_path ? CustomEmojiStorageService::diskName($emoji->disk).'|'.$emoji->media_path : null;
    }

    /**
     * @return array{bytes: string, mime: string, ext: string, width: int, height: int, original_size: int|null, hash: string}|string
     */
    protected function prepare(string $body, bool $shrink): array|string
    {
        $ceiling = CustomEmojiStorageService::ceiling();

        if (! $shrink && strlen($body) > $ceiling) {
            return 'This image is '.$this->bytes(strlen($body)).'. Keep the original only up to '.$this->bytes($ceiling).', or shrink it.';
        }

        $file = CustomEmojiStorageService::prepare($body, $shrink, null, $shrink && CustomEmojiStorageService::webpLocal());

        if (is_array($file) && strlen($file['bytes']) > $ceiling) {
            return 'Still '.$this->bytes(strlen($file['bytes'])).' after shrinking, over the '.$this->bytes($ceiling).' most this server keeps.';
        }

        return $file;
    }

    protected function createFromBytes(string $shortcode, string $body, ?string $origin, ?string $category, bool $shrink): CustomEmoji|string|null
    {
        $file = $this->prepare($body, $shrink);

        if (is_string($file)) {
            return $file;
        }

        return $this->createFromFile($shortcode, $file, $origin, $category);
    }

    /**
     * @param  array{bytes: string, mime: string, ext: string, width: int, height: int, original_size: int|null, hash: string}  $file
     */
    protected function createFromFile(string $shortcode, array $file, ?string $origin, ?string $category): ?CustomEmoji
    {
        try {
            $emoji = DB::transaction(function () use ($shortcode, $origin, $category) {
                $emoji = new CustomEmoji;
                $emoji->shortcode = ':'.$shortcode.':';
                $emoji->domain = $this->localDomain();
                $emoji->image_remote_url = $origin ? Str::limit($origin, 250, '') : null;
                $emoji->category_id = $this->categoryId($category);
                $emoji->save();

                return $emoji;
            });
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (! CustomEmojiStorageService::store($emoji, $file)) {
            $emoji->delete();

            return null;
        }

        $this->forget($shortcode);
        CustomEmojiMaintenanceService::refresh();

        return $emoji;
    }

    protected function fetchLimit(bool $shrink): int
    {
        return $shrink ? CustomEmojiStorageService::intake() : CustomEmojiStorageService::ceiling();
    }

    protected function bytes(int $bytes): string
    {
        if ($bytes >= 1000000) {
            return rtrim(rtrim(number_format($bytes / 1000000, 1), '0'), '.').' MB';
        }

        return max(1, (int) round($bytes / 1000)).' KB';
    }

    /**
     * @return array<int, array{shortcode: string, url: string, category: string|null}>|null
     */
    protected function remoteList(string $domain): ?array
    {
        $key = self::BROWSE_KEY.$domain;
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $body = SecureMediaFetchService::get('https://'.$domain.'/api/v1/custom_emojis', 3_000_000, null, ['Accept' => 'application/json']);
        $json = $body ? json_decode((string) $body, true) : null;

        if (! is_array($json) || ! array_is_list($json)) {
            return null;
        }

        $items = collect($json)
            ->filter(fn ($item) => is_array($item)
                && is_string($item['shortcode'] ?? null)
                && preg_match('/^[a-zA-Z0-9_]{2,60}$/', $item['shortcode'])
                && is_string($item['url'] ?? null)
                && str_starts_with($item['url'], 'https://'))
            ->map(fn ($item) => [
                'shortcode' => $item['shortcode'],
                'url' => $item['url'],
                'category' => is_string($item['category'] ?? null) && trim($item['category']) !== '' ? Str::limit(trim($item['category']), 60, '') : null,
            ])
            ->unique('shortcode')
            ->take(5000)
            ->values()
            ->all();

        Cache::put($key, $items, now()->addMinutes(30));

        return $items;
    }

    protected function cleanDomain(string $value): ?string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('~^https?://~', '', $value) ?? '';
        $value = explode('/', $value)[0];

        if (! preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $value)) {
            return null;
        }

        return $value;
    }

    protected function normalize(string $value): string
    {
        return preg_match(self::SHORTCODE, trim($value), $m) ? $m[1] : trim($value, ': ');
    }

    protected function taken(string $shortcode, ?int $except = null): bool
    {
        return CustomEmoji::query()
            ->where('domain', $this->localDomain())
            ->whereIn('shortcode', [':'.$shortcode.':', $shortcode])
            ->when($except, fn (Builder $q) => $q->where('id', '!=', $except))
            ->exists();
    }

    protected function categoryId(?string $name): ?int
    {
        $name = $name !== null ? trim($name) : '';

        if ($name === '') {
            return null;
        }

        return (int) CustomEmojiCategory::query()->firstOrCreate(['name' => Str::limit($name, 60, '')])->id;
    }

    protected function pruneCategories(): void
    {
        CustomEmojiCategory::query()
            ->whereNotIn('id', CustomEmoji::query()->whereNotNull('category_id')->select('category_id'))
            ->delete();
    }

    protected function categories(): array
    {
        $local = $this->localDomain();

        return CustomEmojiCategory::query()
            ->withCount(['emoji' => fn ($q) => $q->where('domain', $local)])
            ->orderBy('name')
            ->get()
            ->filter(fn (CustomEmojiCategory $c) => $c->emoji_count > 0)
            ->map(fn (CustomEmojiCategory $c) => ['id' => (string) $c->id, 'name' => $c->name, 'count' => (int) $c->emoji_count])
            ->values()
            ->all();
    }

    protected function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 300, function () {
            $local = $this->localDomain();

            return [
                'local' => CustomEmoji::query()->where('domain', $local)->count(),
                'hidden' => CustomEmoji::query()->where('domain', $local)->where('disabled', true)->count(),
                'remote' => CustomEmoji::query()->where('domain', '!=', $local)->count(),
                'servers' => CustomEmoji::query()->where('domain', '!=', $local)->distinct()->count('domain'),
            ];
        });
    }

    protected function forget(string ...$shortcodes): void
    {
        Cache::forget('pf:custom_emoji');
        Cache::forget('pf:admin:custom_emoji:stats');
        Cache::forget(self::STATS_KEY);
        Cache::forget(CustomEmojiMaintenanceService::SUMMARY_KEY);

        foreach ($shortcodes as $code) {
            CustomEmoji::forget($code);
        }
    }

    protected function localDomain(): string
    {
        return (string) config('pixelfed.domain.app');
    }
}
