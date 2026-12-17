<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Profile;
use App\Services\PortfolioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortfolioController extends Controller
{
    public function show(Request $request, string $username): JsonResponse
    {
        $resolved = $this->resolve($username);
        $settings = PortfolioService::settings($resolved['portfolio']);

        return $this->json(PortfolioService::payload($resolved['portfolio'], $resolved['account'], $settings));
    }

    public function link(Request $request, string $username): JsonResponse
    {
        $profileId = Profile::whereNull('domain')->whereUsername($username)->value('id');
        $url = $profileId ? PortfolioService::link((int) $profileId) : null;

        abort_unless($url, 404, 'Record not found');

        return $this->json(['url' => $url]);
    }

    public function posts(Request $request, string $username): JsonResponse
    {
        $this->validate($request, [
            'gallery' => ['sometimes', 'nullable', 'string', 'regex:/^\d+$/'],
            'cursor' => ['sometimes', 'nullable', 'string', 'regex:/^\d+$/'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ]);

        $resolved = $this->resolve($username);
        $settings = PortfolioService::settings($resolved['portfolio']);
        $gallery = $this->gallery($request, $resolved['portfolio'], $settings);

        $page = PortfolioService::posts(
            $resolved['portfolio'],
            $settings,
            $gallery,
            $request->input('cursor'),
            (int) $request->input('limit', PortfolioService::PAGE_SIZE)
        );

        return $this->json([
            'data' => $page['data'],
            'meta' => [
                'gallery' => $gallery ? (string) $gallery->id : null,
                'next_cursor' => $page['next_cursor'],
            ],
        ]);
    }

    public function post(Request $request, string $username, string $id): JsonResponse
    {
        $this->validate($request, [
            'gallery' => ['sometimes', 'nullable', 'string', 'regex:/^\d+$/'],
        ]);

        $resolved = $this->resolve($username);
        $settings = PortfolioService::settings($resolved['portfolio']);
        $gallery = $this->gallery($request, $resolved['portfolio'], $settings);
        $post = PortfolioService::post($resolved['portfolio'], $settings, $id, $gallery);

        abort_unless($post, 404, 'Record not found');

        return $this->json($post);
    }

    protected function resolve(string $username): array
    {
        $resolved = PortfolioService::resolve($username);

        abort_unless($resolved, 404, 'Record not found');

        return $resolved;
    }

    protected function gallery(Request $request, $portfolio, array $settings): ?Collection
    {
        $id = $request->input('gallery');

        if (! $id) {
            return null;
        }

        $gallery = PortfolioService::findGallery($portfolio, $settings, (string) $id);

        abort_unless($gallery, 404, 'Record not found');

        return $gallery;
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
