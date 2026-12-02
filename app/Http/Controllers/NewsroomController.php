<?php

namespace App\Http\Controllers;

use App\Models\Newsroom;
use App\Services\NewsroomService;
use App\Services\WebUiMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class NewsroomController extends Controller
{
    public function index(Request $request): View
    {
        return view('webui', ['meta' => WebUiMeta::newsroom()]);
    }

    public function show(Request $request, $year, $month, $slug): Response|View
    {
        $post = NewsroomService::findPublished($year, $month, (string) $slug, $request->user() !== null);

        if (! $post) {
            return response()->view('webui', ['meta' => WebUiMeta::notFound()], 404);
        }

        return view('webui', ['meta' => WebUiMeta::newsroomPost($post)]);
    }

    public function search(Request $request): RedirectResponse
    {
        return redirect('/site/newsroom');
    }

    public function archive(Request $request): RedirectResponse
    {
        return redirect('/site/newsroom');
    }

    public function timelineApi(Request $request): JsonResponse
    {
        abort_if(! $request->user(), 404);

        $key = 'newsroom:read:profileid:'.$request->user()->profile_id;
        $read = Redis::smembers($key);

        $posts = Newsroom::where('published_at', '<=', now())
            ->whereShowTimeline(true)
            ->whereNotIn('id', $read)
            ->orderBy('id', 'desc')
            ->take(9)
            ->get()
            ->map(function ($post) {
                return [
                    'id' => $post->id,
                    'title' => Str::limit($post->title, 40),
                    'summary' => $post->summary,
                    'url' => $post->show_link ? $post->permalink() : null,
                    'published_at' => $post->published_at->format('F m, Y'),
                ];
            });

        return response()->json($posts, 200, [], JSON_PRETTY_PRINT);
    }

    public function markAsRead(Request $request): JsonResponse
    {
        abort_if(! $request->user(), 404);

        $this->validate($request, [
            'id' => 'required|integer|min:1',
        ]);

        $news = Newsroom::where('published_at', '<=', now())
            ->findOrFail($request->input('id'));

        $key = 'newsroom:read:profileid:'.$request->user()->profile_id;

        Redis::sadd($key, $news->id);

        return response()->json(['code' => 200]);
    }
}
