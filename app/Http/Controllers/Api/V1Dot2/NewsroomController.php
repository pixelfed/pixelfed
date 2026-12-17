<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Newsroom;
use App\Services\NewsroomService;
use App\Services\PublicContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NewsroomController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $signedIn = $this->signedIn($request);

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:30',
            'cursor' => 'sometimes|nullable|string|max:500',
        ]);

        $page = NewsroomService::publishedQuery($signedIn)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->cursorPaginate((int) $request->input('limit', 12));

        return $this->json([
            'data' => collect($page->items())->map(fn (Newsroom $post) => NewsroomService::presentPublic($post))->values()->all(),
            'meta' => [
                'next_cursor' => $page->nextCursor()?->encode(),
            ],
        ]);
    }

    public function show(Request $request, string $year, string $month, string $slug): JsonResponse
    {
        $post = NewsroomService::findPublished($year, $month, $slug, $this->signedIn($request));

        abort_unless($post, 404, 'Record not found');

        return $this->json(NewsroomService::presentPublic($post, true));
    }

    protected function signedIn(Request $request): bool
    {
        $signedIn = $request->user() !== null || Auth::guard('api')->check();

        abort_if(PublicContentService::restricted() && ! $signedIn, 403, 'This server requires an account');

        return $signedIn;
    }

    protected function json(mixed $data): JsonResponse
    {
        return response()->json($data, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
