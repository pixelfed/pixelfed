<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\CustomEmoji;
use App\Models\CustomEmojiCategory;
use App\Services\Admin\StaffService;
use App\Services\ConfigCacheService;
use App\Services\SecureMediaFetchService;
use App\Util\Site\Config;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class EmojiController extends AdminApiController
{
    public const FILTERS = ['all', 'hidden', 'remote'];

    public const MIMES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public const SHORTCODE = '/^:?([a-zA-Z0-9_]{2,60}):?$/';

    private const PER_PAGE = 60;

    private const COPY_LIMIT = 100;

    private const BROWSE_KEY = 'pf:admin:emoji:browse:v1:';

    private const STATS_KEY = 'pf:admin:emoji:stats:v1';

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

        return $this->json([
            'data' => $items->take(self::PER_PAGE)->map(fn (CustomEmoji $emoji) => $this->present($emoji))->values()->all(),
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
                'max_size' => (int) config('federation.custom_emoji.max_size'),
                'types' => array_values(array_unique(self::MIMES)),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);

        $maxKb = max(1, (int) floor((int) config('federation.custom_emoji.max_size') / 1000));

        $data = $request->validate([
            'shortcode' => ['required', 'string', 'regex:'.self::SHORTCODE],
            'category' => 'sometimes|nullable|string|max:60',
            'file' => 'required|file|mimes:png,jpg,jpeg,gif,webp|max:'.$maxKb,
        ], [
            'shortcode.regex' => 'Use 2 to 60 letters, numbers or underscores.',
        ]);

        $shortcode = $this->normalize($data['shortcode']);

        if ($this->taken($shortcode)) {
            return $this->json(['message' => ':'.$shortcode.': is already used here.', 'errors' => ['shortcode' => [':'.$shortcode.': is already used here.']]], 422);
        }

        $file = $request->file('file');
        $mime = (string) $file->getMimeType();

        if (! isset(self::MIMES[$mime])) {
            return $this->json(['message' => 'Use a PNG, JPG, GIF or WebP image.', 'errors' => ['file' => ['Use a PNG, JPG, GIF or WebP image.']]], 422);
        }

        $emoji = DB::transaction(function () use ($shortcode, $data, $file, $mime) {
            $emoji = new CustomEmoji;
            $emoji->shortcode = ':'.$shortcode.':';
            $emoji->domain = $this->localDomain();
            $emoji->category_id = $this->categoryId($data['category'] ?? null);
            $emoji->save();

            $name = $emoji->id.'.'.self::MIMES[$mime];
            $file->storePubliclyAs('public/emoji', $name);
            $emoji->media_path = 'emoji/'.$name;
            $emoji->save();

            return $emoji;
        });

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

        if ($emoji->media_path && ! CustomEmoji::query()->where('id', '!=', $emoji->id)->where('media_path', $emoji->media_path)->exists()) {
            Storage::delete('public/'.$emoji->media_path);
        }

        $this->audit($actor, 'emoji.delete', 'emoji', (int) $emoji->id, ['shortcode' => $shortcode, 'domain' => $emoji->domain]);
        $emoji->delete();
        $this->pruneCategories();
        $this->forget($shortcode);

        return $this->json(['deleted' => true]);
    }

    public function copy(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'emoji', true);

        $data = $request->validate([
            'shortcode' => ['sometimes', 'nullable', 'string', 'regex:'.self::SHORTCODE],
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

        $body = $source->media_path && Storage::exists('public/'.$source->media_path)
            ? Storage::get('public/'.$source->media_path)
            : ($source->image_remote_url ? SecureMediaFetchService::get($source->image_remote_url, $this->maxBytes()) : false);

        $emoji = $body ? $this->createFromBytes($shortcode, (string) $body, $source->image_remote_url ?? $source->uri, null) : null;

        if (! $emoji) {
            return $this->json(['message' => 'The image could not be copied. It may be too large or not a supported type.'], 422);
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
        ]);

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
            $body = SecureMediaFetchService::get($item['url'], $this->maxBytes());
            $emoji = $body ? $this->createFromBytes($item['shortcode'], (string) $body, $item['url'], $category) : null;

            if (! $emoji) {
                $skipped[] = ['shortcode' => $code, 'reason' => 'The image could not be downloaded or is too large.'];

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

    protected function present(CustomEmoji $emoji): array
    {
        $local = $emoji->domain === $this->localDomain();
        $source = $local && $emoji->image_remote_url ? parse_url($emoji->image_remote_url, PHP_URL_HOST) : null;

        return [
            'id' => (string) $emoji->id,
            'shortcode' => trim($emoji->shortcode, ':'),
            'url' => $emoji->media_path ? url('storage/'.$emoji->media_path) : $emoji->image_remote_url,
            'local' => $local,
            'domain' => $local ? null : $emoji->domain,
            'enabled' => ! $emoji->disabled,
            'category' => $emoji->category ? ['id' => (string) $emoji->category->id, 'name' => $emoji->category->name] : null,
            'copied_from' => $source ?: null,
            'created_at' => $emoji->created_at?->toJSON(),
        ];
    }

    protected function createFromBytes(string $shortcode, string $body, ?string $origin, ?string $category): ?CustomEmoji
    {
        if (strlen($body) === 0 || strlen($body) > $this->maxBytes()) {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: '';

        if (! isset(self::MIMES[$mime])) {
            return null;
        }

        try {
            $emoji = DB::transaction(function () use ($shortcode, $body, $origin, $category, $mime) {
                $emoji = new CustomEmoji;
                $emoji->shortcode = ':'.$shortcode.':';
                $emoji->domain = $this->localDomain();
                $emoji->image_remote_url = $origin ? Str::limit($origin, 250, '') : null;
                $emoji->category_id = $this->categoryId($category);
                $emoji->save();

                $path = 'emoji/'.$emoji->id.'.'.self::MIMES[$mime];
                Storage::put('public/'.$path, $body, 'public');
                $emoji->media_path = $path;
                $emoji->save();

                return $emoji;
            });
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $this->forget($shortcode);

        return $emoji;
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

        foreach ($shortcodes as $code) {
            Cache::forget(CustomEmoji::CACHE_KEY.$code);
        }
    }

    protected function maxBytes(): int
    {
        return max(1, (int) config('federation.custom_emoji.max_size'));
    }

    protected function localDomain(): string
    {
        return (string) config('pixelfed.domain.app');
    }
}
