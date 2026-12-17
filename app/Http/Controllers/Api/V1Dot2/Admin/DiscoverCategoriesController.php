<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\DiscoverCategory;
use App\Models\DiscoverCategoryHashtag;
use App\Models\Hashtag;
use App\Models\Media;
use App\Models\Status;
use App\Services\DiscoverRankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class DiscoverCategoriesController extends AdminApiController
{
    private const MAX_HASHTAGS = 20;

    public function index(Request $request): JsonResponse
    {
        $this->staffAny($request, ['discover', 'hashtags']);

        $categories = DiscoverCategory::query()->with(['media', 'hashtags'])->orderBy('order')->orderBy('id')->get();

        return $this->json([
            'data' => $categories->map(fn (DiscoverCategory $category) => $this->present($category))->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staffAny($request, ['discover', 'hashtags'], true);

        $data = $this->validated($request);
        $slug = $this->slug($data['name']);

        abort_if(DiscoverCategory::query()->where('slug', $slug)->exists(), 422, 'A category with that name already exists.');

        $category = new DiscoverCategory;
        $category->name = $data['name'];
        $category->slug = $slug;
        $category->active = $data['active'];
        $category->order = ((int) DiscoverCategory::query()->max('order')) + 1;
        $category->media_id = $this->coverMedia($data['cover'])->id;
        $category->save();

        $this->syncHashtags($category, $data['hashtags']);
        $this->audit($actor, 'discover.category_create', 'discover_category', (int) $category->id, ['name' => $category->name]);
        DiscoverRankingService::forget();

        return $this->json($this->present($category->fresh(['media', 'hashtags']) ?? $category), 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $actor = $this->staffAny($request, ['discover', 'hashtags'], true);

        $category = DiscoverCategory::query()->findOrFail((int) $id);
        $data = $this->validated($request, $category);
        $slug = $this->slug($data['name']);

        abort_if(DiscoverCategory::query()->whereKeyNot($category->id)->where('slug', $slug)->exists(), 422, 'A category with that name already exists.');

        $category->name = $data['name'];
        $category->slug = $slug;
        $category->active = $data['active'];

        if ($data['cover'] !== null && $data['cover'] !== '') {
            $category->media_id = $this->coverMedia($data['cover'])->id;
        }

        $category->save();

        $this->syncHashtags($category, $data['hashtags']);
        $this->audit($actor, 'discover.category_update', 'discover_category', (int) $category->id, ['name' => $category->name]);
        DiscoverRankingService::forget();

        return $this->json($this->present($category->fresh(['media', 'hashtags']) ?? $category));
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $actor = $this->staffAny($request, ['discover', 'hashtags'], true);

        $category = DiscoverCategory::query()->findOrFail((int) $id);
        $name = $category->name;

        DiscoverCategoryHashtag::query()->where('discover_category_id', $category->id)->delete();
        $category->delete();

        $this->audit($actor, 'discover.category_delete', 'discover_category', (int) $id, ['name' => $name]);

        DiscoverRankingService::forget();

        return $this->json(['deleted' => true]);
    }

    public function order(Request $request): JsonResponse
    {
        $actor = $this->staffAny($request, ['discover', 'hashtags'], true);

        $data = $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'required|integer|min:1',
        ]);

        foreach (array_values($data['ids']) as $index => $id) {
            DiscoverCategory::query()->whereKey((int) $id)->update(['order' => $index + 1]);
        }

        $this->audit($actor, 'discover.category_order');

        DiscoverRankingService::forget();

        return $this->index($request);
    }

    /**
     * @return array{name: string, active: bool, cover: string|null, hashtags: array<int, string>}
     */
    private function validated(Request $request, ?DiscoverCategory $category = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|min:1|max:40',
            'active' => 'required|boolean',
            'cover' => [$category ? 'nullable' : 'required', 'string', 'max:500'],
            'hashtags' => 'present|array|max:'.self::MAX_HASHTAGS,
            'hashtags.*' => 'string|max:100',
        ]);

        $tags = [];

        foreach ($data['hashtags'] as $tag) {
            $tag = ltrim(trim((string) $tag), '#');

            if ($tag !== '') {
                $tags[mb_strtolower($tag)] = $tag;
            }
        }

        return [
            'name' => trim(strip_tags($data['name'])),
            'active' => (bool) $data['active'],
            'cover' => isset($data['cover']) ? trim((string) $data['cover']) : null,
            'hashtags' => array_values($tags),
        ];
    }

    private function slug(string $name): string
    {
        $slug = Str::slug($name);

        abort_if($slug === '', 422, 'Use letters or numbers in the name.');

        return $slug;
    }

    private function coverMedia(string $cover): Media
    {
        $id = null;

        if (ctype_digit($cover)) {
            $id = (int) $cover;
        } elseif (preg_match('#/p/[^/]+/(\d+)#', $cover, $match) || preg_match('#/(?:i/web/post|post)/(\d+)#', $cover, $match)) {
            $id = (int) $match[1];
        }

        abort_unless($id, 422, 'Paste a link to a post on this server, or its ID.');

        $status = Status::query()->whereKey($id)->whereNull('deleted_at')->first();

        abort_unless($status && in_array($status->scope, ['public', 'unlisted'], true) && ! $status->is_nsfw, 422, 'Pick a public post without a content warning.');

        $media = Media::query()
            ->where('status_id', $status->id)
            ->where('mime', 'like', 'image/%')
            ->orderBy('order')
            ->first();

        abort_unless($media, 422, 'That post has no photo to use as a cover.');

        return $media;
    }

    /**
     * @param  array<int, string>  $names
     */
    private function syncHashtags(DiscoverCategory $category, array $names): void
    {
        $hashtags = Hashtag::query()
            ->whereIn('name', $names ?: [''])
            ->orWhereIn('slug', array_map(fn (string $name) => Str::slug($name), $names) ?: [''])
            ->get();

        $missing = array_values(array_filter($names, fn (string $name) => ! $hashtags->contains(fn (Hashtag $tag) => mb_strtolower($tag->name) === mb_strtolower($name))));

        if ($missing !== []) {
            abort(422, 'Nobody has used #'.$missing[0].' here yet.');
        }

        $ids = $hashtags->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        DiscoverCategoryHashtag::query()
            ->where('discover_category_id', $category->id)
            ->whereNotIn('hashtag_id', $ids ?: [0])
            ->delete();

        foreach ($ids as $hashtagId) {
            DiscoverCategoryHashtag::query()->firstOrCreate([
                'discover_category_id' => $category->id,
                'hashtag_id' => $hashtagId,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(DiscoverCategory $category): array
    {
        $cover = null;

        try {
            $cover = $category->media ? $category->media->thumbnailUrl() : null;
        } catch (Throwable) {
            $cover = null;
        }

        return [
            'id' => (string) $category->id,
            'name' => (string) $category->name,
            'slug' => (string) $category->slug,
            'active' => (bool) $category->active,
            'order' => (int) $category->order,
            'cover' => $cover,
            'cover_post_id' => $category->media?->status_id ? (string) $category->media->status_id : null,
            'hashtags' => $category->hashtags->pluck('name')->map(fn ($name) => (string) $name)->values()->all(),
            'url' => $category->url(),
        ];
    }
}
