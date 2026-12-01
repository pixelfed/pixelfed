<?php

namespace App\Http\Controllers;

use App\Models\Newsroom;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class NewsroomController extends Controller
{
    public function index(Request $request): View
    {
        if ($request->user() !== null) {
            $posts = Newsroom::where('published_at', '<=', now())->latest()->paginate(9);
        } else {
            $posts = Newsroom::where('published_at', '<=', now())
                ->whereAuthOnly(false)
                ->latest()
                ->paginate(3);
        }

        return view('site.news.home', ['posts' => $posts]);
    }

    public function show(Request $request, $year, $month, $slug): View
    {
        $post = Newsroom::where('published_at', '<=', now())
            ->whereSlug($slug)
            ->whereYear('published_at', $year)
            ->whereMonth('published_at', $month)
            ->firstOrFail();
        abort_if($post->auth_only && ! $request->user(), 404);

        return view('site.news.post.show', ['post' => $post]);
    }

    public function search(Request $request): void
    {
        abort(404);
        $this->validate($request, [
            'q' => 'nullable',
        ]);
    }

    public function archive(Request $request): View
    {
        abort(404);

        return view('site.news.archive.index');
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
