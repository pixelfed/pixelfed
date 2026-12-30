<?php

namespace App\Http\Controllers;

use App\Services\AccountService;
use App\Services\EmbedService;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Passport\Http\Middleware\CreateFreshApiToken;

class EmbedController extends Controller
{
    public const array SESSIONLESS = [
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        AuthenticateSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        CreateFreshApiToken::class,
    ];

    public function post(Request $request, string $username, string $id): Response
    {
        $theme = EmbedService::theme($request->query('theme'), $request->query('ui-mode'));
        $status = EmbedService::post($id, $username);

        if (! $status) {
            return $this->unavailable('post', $theme);
        }

        $media = array_values(array_filter(
            $status['media_attachments'],
            fn ($item) => is_array($item) && is_string($item['preview_url'] ?? $item['url'] ?? null)
        ));

        return $this->respond(view('embed.post', [
            'status' => $status,
            'account' => $status['account'],
            'media' => $media,
            'ratio' => EmbedService::ratio($status),
            'caption' => $this->flag($request->query('caption')),
            'likes' => $this->flag($request->query('likes')),
            'compact' => $request->query('layout') === 'compact',
            'theme' => $theme,
            'profileUrl' => url('/@'.$status['account']['username']),
            'followUrl' => url('/i/intent/follow').'?'.http_build_query(['user' => $status['account']['username']]),
        ]));
    }

    public function profile(Request $request, string $username): Response
    {
        $theme = EmbedService::theme($request->query('theme'), $request->query('ui-mode'));
        $account = EmbedService::profile($username);

        if (! $account) {
            return $this->unavailable('profile', $theme);
        }

        $settings = AccountService::getAccountSettings($account['id']);

        return $this->respond(view('embed.profile', [
            'account' => $account,
            'tiles' => EmbedService::tiles((int) $account['id'], EmbedService::gridSize($request->query('posts'))),
            'followers' => (bool) ($settings['show_profile_follower_count'] ?? true),
            'theme' => $theme,
            'profileUrl' => url('/@'.$account['username']),
            'followUrl' => url('/i/intent/follow').'?'.http_build_query(['user' => $account['username']]),
        ]));
    }

    public function oembed(Request $request): JsonResponse
    {
        $this->validate($request, [
            'url' => 'required|string|max:500',
            'maxwidth' => 'sometimes|nullable|integer|min:1',
            'maxheight' => 'sometimes|nullable|integer|min:1',
            'format' => 'sometimes|nullable|string|max:10',
        ]);

        if ($request->filled('format') && strtolower((string) $request->input('format')) !== 'json') {
            return response()->json(['error' => 'Only the json format is supported'], 501);
        }

        $payload = EmbedService::oembed((string) $request->input('url'), $request->input('maxwidth'), $request->input('maxheight'));

        if (! $payload) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json($payload, 200, [
            'Cache-Control' => 'public, max-age=3600',
            'Access-Control-Allow-Origin' => '*',
        ], JSON_UNESCAPED_SLASHES);
    }

    protected function unavailable(string $kind, string $theme): Response
    {
        return $this->respond(view('embed.unavailable', ['kind' => $kind, 'theme' => $theme]), 404);
    }

    protected function respond(mixed $view, int $status = 200): Response
    {
        return response($view, $status)->withHeaders([
            'Content-Security-Policy' => 'frame-ancestors *',
            'Cache-Control' => 'public, max-age='.EmbedService::CACHE_SECONDS,
        ]);
    }

    protected function flag(mixed $value): bool
    {
        return $value === null ? true : (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true);
    }
}
