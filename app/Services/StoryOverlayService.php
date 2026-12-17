<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\Story;

class StoryOverlayService
{
    public const MAX_REMOTE = 8;

    private const TYPES = ['text', 'mention', 'hashtag', 'url'];

    private const FONTS = ['default', 'serif', 'mono', 'rounded', 'bold'];

    public const BACKGROUND_PATTERN = '/^(transparent|#[0-9A-Fa-f]{6})$/D';

    public static function forFederation(Story $story): array
    {
        $overlays = is_array($story->story) ? ($story->story['overlays'] ?? []) : [];
        if (! is_array($overlays)) {
            return [];
        }

        $host = config('pixelfed.domain.app');
        $out = [];
        foreach ($overlays as $overlay) {
            $clean = self::clean($overlay);
            if (! $clean) {
                continue;
            }
            if ($clean['type'] === 'mention' && ! str_contains($clean['content'], '@')) {
                $mentioned = Profile::whereUsername($clean['content'])->whereNull('domain')->first();
                if ($mentioned) {
                    $clean['href'] = $mentioned->permalink();
                }
                $clean['content'] = $clean['content'].'@'.$host;
            }
            $out[] = $clean;
        }

        return $out;
    }

    public static function fromRemote(mixed $overlays, ?string $authorDomain): array
    {
        if (! is_array($overlays)) {
            return [];
        }

        $out = [];
        foreach (array_slice(array_values($overlays), 0, self::MAX_REMOTE) as $overlay) {
            $clean = self::clean($overlay);
            if (! $clean) {
                continue;
            }
            if ($clean['type'] === 'mention' && ! str_contains($clean['content'], '@')) {
                if (! $authorDomain) {
                    continue;
                }
                $clean['content'] = $clean['content'].'@'.$authorDomain;
            }
            unset($clean['href']);
            $out[] = $clean;
        }

        return $out;
    }

    private static function clean(mixed $overlay): ?array
    {
        if (! is_array($overlay) || ! in_array($overlay['type'] ?? null, self::TYPES, true) || ! is_string($overlay['content'] ?? null)) {
            return null;
        }

        $type = $overlay['type'];
        $content = trim(strip_tags($overlay['content']));
        if ($content === '' || mb_strlen($content) > 250) {
            return null;
        }

        if ($type === 'mention') {
            $content = ltrim($content, '@');
            if (! preg_match('/^[A-Za-z0-9_.-]{1,64}(@[A-Za-z0-9.-]{1,253})?$/', $content)) {
                return null;
            }
        } elseif ($type === 'hashtag') {
            if (! preg_match('/^#[\p{L}\p{N}_]{1,64}$/u', $content)) {
                return null;
            }
        } elseif ($type === 'url') {
            if (! filter_var($content, FILTER_VALIDATE_URL) || strtolower((string) parse_url($content, PHP_URL_SCHEME)) !== 'https') {
                return null;
            }
        }

        $clean = ['type' => $type, 'content' => $content];
        foreach (['x' => [0, 1], 'y' => [0, 1], 'absoluteX' => [-1080, 2160], 'absoluteY' => [-1920, 3840], 'scale' => [0.1, 5], 'absoluteScale' => [0.1, 5], 'rotation' => [-360, 360], 'fontSize' => [10, 180], 'width' => [0, 2], 'height' => [0, 2]] as $key => [$min, $max]) {
            if (isset($overlay[$key]) && is_numeric($overlay[$key])) {
                $clean[$key] = round(min(max((float) $overlay[$key], $min), $max), 4);
            }
        }
        if (is_string($overlay['color'] ?? null) && preg_match('/^#[0-9A-Fa-f]{6}$/', $overlay['color'])) {
            $clean['color'] = strtoupper($overlay['color']);
        }
        if (is_string($overlay['backgroundColor'] ?? null) && preg_match(self::BACKGROUND_PATTERN, $overlay['backgroundColor'])) {
            $clean['backgroundColor'] = $overlay['backgroundColor'] === 'transparent' ? 'transparent' : strtoupper($overlay['backgroundColor']);
        }
        if (in_array($overlay['fontFamily'] ?? null, self::FONTS, true)) {
            $clean['fontFamily'] = $overlay['fontFamily'];
        }
        if (is_string($overlay['href'] ?? null) && filter_var($overlay['href'], FILTER_VALIDATE_URL)) {
            $clean['href'] = $overlay['href'];
        }

        return $clean;
    }
}
