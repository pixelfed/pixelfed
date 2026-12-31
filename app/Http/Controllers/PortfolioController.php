<?php

namespace App\Http\Controllers;

use App\Models\CustomEmoji;
use App\Services\AccountService;
use App\Services\PortfolioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class PortfolioController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->profile_id && $user->username) {
            return redirect(PortfolioService::resolve($user->username)
                ? PortfolioService::url($user->username)
                : PortfolioService::settingsUrl());
        }

        return redirect(config('app.url'));
    }

    public function settings(): RedirectResponse
    {
        return redirect(PortfolioService::settingsUrl());
    }

    public function myRedirect(): RedirectResponse
    {
        return redirect(PortfolioService::settingsUrl());
    }

    public function show(Request $request, string $username): Response
    {
        return $this->render($request, $username);
    }

    public function showCv(Request $request, string $username): Response
    {
        return $this->render($request, $username, cv: true);
    }

    public function showGallery(Request $request, string $username, string $gallery): Response
    {
        return $this->render($request, $username, $gallery);
    }

    public function showPost(Request $request, string $username, string $id): Response
    {
        $gallery = $request->query('gallery');

        return $this->render($request, $username, is_string($gallery) && ctype_digit($gallery) ? $gallery : null, $id);
    }

    public function getRssFeed(Request $request, string $username): Response
    {
        $resolved = PortfolioService::resolve($username);

        abort_unless($resolved, 404);

        $settings = PortfolioService::settings($resolved['portfolio']);

        abort_unless($settings['rss_enabled'], 404);

        $account = PortfolioService::account($resolved['account'], $settings);
        $name = $settings['title'] ?: (CustomEmoji::strip($account['display_name'], $account['emojis']) ?: $account['username']);
        $portfolioUrl = PortfolioService::url($account['username']);
        $posts = PortfolioService::posts($resolved['portfolio'], array_merge($settings, ['sensitive' => 'hide']), null, null, 20)['data'];

        $items = collect($posts)->map(fn (array $post) => [
            'title' => $post['caption'] ? Str::limit(Str::before(CustomEmoji::strip($post['caption'], $post['emojis']), "\n"), 80) : 'Photo by '.$name,
            'link' => $portfolioUrl.'/'.$post['id'],
            'description' => $post['caption'] ? CustomEmoji::strip($post['caption'], $post['emojis']) : null,
            'date' => $post['created_at'] ? Carbon::parse($post['created_at'])->toRssString() : null,
            'media' => $post['media'],
        ])->all();

        return response()
            ->view('portfolio.feed', [
                'title' => $name,
                'link' => $portfolioUrl,
                'self' => PortfolioService::rssUrl($account['username']),
                'description' => $settings['tagline'] ?: 'Photos by '.$name,
                'now' => now()->toRssString(),
                'items' => $items,
            ])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    public function getApFeed(Request $request, string $username): JsonResponse
    {
        $this->validate($request, [
            'page' => ['sometimes', 'integer', 'min:1', 'max:10'],
        ]);

        $resolved = PortfolioService::resolve($username);

        abort_unless($resolved, 404);

        $portfolio = $resolved['portfolio'];
        $settings = PortfolioService::settings($portfolio);
        $base = $portfolio->permalink('.json');

        $res = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $base,
            'type' => 'OrderedCollection',
        ];

        if (! $request->has('page')) {
            $res['first'] = $base.'?page=1';

            return $this->activityJson($res);
        }

        $page = (int) $request->input('page');
        $urls = collect(PortfolioService::posts($portfolio, array_merge($settings, ['sensitive' => 'hide']), null, null, 100, true)['data'])
            ->pluck('url')
            ->filter()
            ->values();

        $items = $urls->slice(($page - 1) * 10, 10)->values();

        $res['id'] = $base.'?page='.$page;
        $res['type'] = 'OrderedCollectionPage';
        $res['partOf'] = $base;
        $res['orderedItems'] = $items->all();

        if ($page < 10 && $urls->count() > $page * 10) {
            $res['next'] = $base.'?page='.($page + 1);
        }

        return $this->activityJson($res);
    }

    protected function render(Request $request, string $username, ?string $gallery = null, ?string $post = null, bool $cv = false): Response
    {
        if (PortfolioService::usesSeparateDomain()) {
            URL::useAssetOrigin(PortfolioService::origin());
        }

        $resolved = PortfolioService::resolve($username);
        $payload = $resolved ? PortfolioService::bootstrap($resolved, $gallery, $post) : null;

        if ($payload && $cv && empty($payload['settings']['cv'])) {
            $payload = null;
        }

        if (! $resolved || ! $payload) {
            return response()->view('portfolio.app', [
                'payload' => [
                    'base' => PortfolioService::basePath().'/',
                    'missing' => true,
                    'urls' => ['app' => rtrim((string) config('app.url'), '/')],
                ],
                'meta' => [
                    'title' => 'Portfolio not found',
                    'description' => null,
                    'image' => null,
                    'robots' => 'noindex, nofollow',
                    'rss' => null,
                    'canonical' => $request->url(),
                    'background' => '#ffffff',
                    'text' => '#111113',
                    'scheme' => 'light',
                    'name' => config_cache('app.name') ?: 'Pixelfed',
                ],
            ], 404);
        }

        if ((int) $request->user()?->profile_id === (int) $resolved['profile']->id) {
            $payload['edit'] = PortfolioService::settingsUrl();
        }

        return response()->view('portfolio.app', [
            'payload' => $payload,
            'meta' => $this->meta($request, $resolved, $payload, $cv),
        ]);
    }

    protected function meta(Request $request, array $resolved, array $payload, bool $cv = false): array
    {
        $settings = $payload['settings'];
        $account = $payload['account'];
        $name = $settings['title'] ?: (CustomEmoji::strip($account['display_name'], $account['emojis'] ?? []) ?: $account['username']);
        $post = $payload['post']['post'] ?? null;
        $caption = $post && $post['caption'] ? CustomEmoji::strip($post['caption'], $post['emojis'] ?? []) : null;
        $bio = $account['bio'] ? CustomEmoji::strip($account['bio'], $account['emojis'] ?? []) : null;
        $galleryId = $payload['feed']['gallery'] ?? $payload['post']['gallery'] ?? null;
        $gallery = $galleryId ? collect($payload['galleries'])->firstWhere('id', $galleryId) : null;

        $privacy = AccountService::getAccountSettings($resolved['profile']->id);
        $searchable = (bool) ($privacy['crawlable'] ?? true)
            && (bool) ($privacy['indexable'] ?? true)
            && ! $resolved['profile']->unlisted;

        if ($post) {
            $title = ($caption ? Str::limit(Str::before($caption, "\n"), 70) : 'Photo').' | '.$name;
        } elseif ($cv) {
            $title = PortfolioService::cvLabel($settings).' | '.$name;
        } elseif ($gallery) {
            $title = $gallery['title'].' | '.$name;
        } else {
            $title = $name;
        }

        $image = null;

        if ($post && ! $post['sensitive']) {
            $media = $post['media'][0] ?? null;
            $image = $media ? ($media['type'] === 'image' ? $media['url'] : $media['preview_url']) : null;
        } elseif (! $post) {
            $image = $payload['cover']['url'] ?? null;

            if (! $image) {
                $first = collect($payload['feed']['data'] ?? [])->first(fn ($item) => ! $item['sensitive']);
                $image = $first['media'][0]['preview_url'] ?? null;
            }
        }

        $description = $caption ?? $gallery['description'] ?? $settings['tagline'] ?? $settings['statement'] ?? $bio;
        $dark = $this->isDark($settings['colors']['background']);

        return [
            'title' => $title,
            'description' => $description ? Str::limit(Str::squish($description), 200) : null,
            'image' => $image,
            'robots' => $searchable ? null : 'noindex, nofollow',
            'rss' => $payload['urls']['rss'] ?? null,
            'canonical' => $request->url(),
            'background' => $settings['colors']['background'],
            'text' => $settings['colors']['text'],
            'scheme' => $dark ? 'dark' : 'light',
            'name' => $name,
        ];
    }

    protected function isDark(string $hex): bool
    {
        $hex = ltrim($hex, '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) < 128;
    }

    protected function activityJson(array $data): JsonResponse
    {
        return response()
            ->json($data, 200, [], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
            ->header('Content-Type', 'application/activity+json');
    }
}
