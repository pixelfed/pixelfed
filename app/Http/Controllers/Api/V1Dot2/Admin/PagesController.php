<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Page;
use App\Services\ConfigCacheService;
use App\Services\SitePageService;
use App\Util\Site\Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class PagesController extends AdminApiController
{
    public const ORDER = ['terms', 'privacy', 'community-guidelines', 'legal-notice'];

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'pages');

        return $this->json([
            'data' => array_map(fn (string $key) => $this->present($key), self::ORDER),
        ]);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        $actor = $this->staff($request, 'pages', true);

        abort_unless(in_array($key, self::ORDER, true), 404);

        $data = $request->validate([
            'title' => 'sometimes|nullable|string|max:120',
            'content' => 'required|string|max:200000',
            'active' => 'required|boolean',
        ]);

        $content = trim(SitePageService::clean($data['content']));

        abort_if(trim(strip_tags($content)) === '', 422, 'The page is empty. Write something, or use the default instead.');

        $meta = SitePageService::PAGES[$key];
        $page = Page::query()->firstOrNew(['slug' => $meta['slug']]);
        $created = ! $page->exists;
        $page->title = filled($data['title'] ?? null) ? trim(strip_tags((string) $data['title'])) : null;
        $page->content = $content;
        $page->active = (bool) $data['active'];
        $page->save();

        $this->changed($key);

        $this->audit($actor, $created ? 'page.create' : 'page.update', 'page', (int) $page->id, [
            'page' => $key,
            'active' => (bool) $page->active,
        ]);

        return $this->json($this->present($key));
    }

    public function destroy(Request $request, string $key): JsonResponse
    {
        $actor = $this->staff($request, 'pages', true);

        abort_unless(in_array($key, self::ORDER, true), 404);

        $deleted = Page::query()->where('slug', SitePageService::PAGES[$key]['slug'])->delete();

        $this->changed($key);

        if ($deleted) {
            $this->audit($actor, 'page.reset', null, null, ['page' => $key]);
        }

        return $this->json($this->present($key));
    }

    private function changed(string $key): void
    {
        Cache::forget(SitePageService::PAGES[$key]['cache']);

        if ($key === 'legal-notice') {
            $live = Page::query()
                ->where('slug', SitePageService::PAGES[$key]['slug'])
                ->where('active', true)
                ->whereNotNull('content')
                ->exists();

            ConfigCacheService::put('instance.has_legal_notice', $live);
            Cache::forget(Config::CACHE_KEY);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(string $key): array
    {
        $meta = SitePageService::PAGES[$key];
        $page = Page::query()->where('slug', $meta['slug'])->first();
        $custom = $page && filled($page->content);
        $default = $meta['default'] ? $this->defaultContent($meta['default']) : null;

        $status = match (true) {
            $custom && $page->active => 'custom',
            $custom => 'off',
            $default !== null => 'default',
            default => 'none',
        };

        return [
            'key' => $key,
            'path' => $meta['slug'],
            'url' => url($meta['slug']),
            'default_title' => $meta['title'],
            'title' => $custom && filled($page->title) ? (string) $page->title : $meta['title'],
            'content' => $custom ? (string) $page->content : ($default ?? ''),
            'status' => $status,
            'has_default' => $default !== null,
            'updated_at' => $custom ? $page->updated_at?->toIso8601String() : null,
        ];
    }

    private function defaultContent(string $view): ?string
    {
        try {
            return trim(SitePageService::clean(view($view)->render()));
        } catch (Throwable) {
            return null;
        }
    }
}
