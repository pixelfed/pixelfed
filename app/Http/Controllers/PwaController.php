<?php

namespace App\Http\Controllers;

use App\Services\BrandingService;
use App\Services\PwaService;
use App\Services\WebUiMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        return response()->json(PwaService::manifest(), 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function offline(): Response
    {
        return response()->view('pwa.offline', ['name' => WebUiMeta::siteName(), 'themeColors' => BrandingService::themeColors(), 'logo' => BrandingService::offlineLogo()])
            ->header('Cache-Control', 'no-cache');
    }

    public function share(Request $request): RedirectResponse
    {
        $parts = collect(['text', 'title', 'url'])
            ->map(fn (string $key) => is_string($request->input($key)) ? trim($request->input($key)) : '')
            ->filter()
            ->unique()
            ->values();

        $text = $parts->reject(fn (string $part) => $parts->contains(fn (string $other) => $other !== $part && str_contains($other, $part)))->implode("\n");

        return redirect($text === '' ? '/compose' : '/compose?'.http_build_query(['text' => mb_substr($text, 0, 1000)]));
    }
}
