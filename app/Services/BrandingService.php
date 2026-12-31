<?php

namespace App\Services;

use App\Models\UIKit;
use App\Util\BrandPalette;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class BrandingService
{
    public const CACHE_KEY = 'pf:branding:v1';

    public const LOGOS = ['mark', 'color', 'tint', 'letter', 'own', 'none'];

    public const LOGIN_LAYOUTS = ['side', 'behind'];

    private const DEFAULTS = [
        'logo' => 'mark',
        'color' => BrandPalette::BLACK,
        'level' => 'buttons',
        'login_layout' => 'side',
        'cloud' => '0',
    ];

    public static function state(): array
    {
        try {
            return Cache::memo()->remember(self::CACHE_KEY, 86400, function () {
                $rows = UIKit::where('k', 'like', 'brand.%')->get(['k', 'v', 'meta'])->keyBy('k');
                $state = ['images' => []];

                foreach (self::DEFAULTS as $key => $default) {
                    $state[$key] = $rows->get("brand.{$key}")?->v ?? $default;
                }

                foreach (BrandImageService::SLOTS as $slot => $spec) {
                    $meta = $rows->get("brand.image.{$slot}")?->meta;

                    if (Arr::has($meta['files'] ?? [], $spec['files'])) {
                        $state['images'][$slot] = $meta;
                    }
                }

                if ($state['logo'] === 'own' && ! isset($state['images']['logo'])) {
                    $state['logo'] = 'mark';
                }

                return $state;
            });
        } catch (Throwable) {
            return self::DEFAULTS + ['images' => []];
        }
    }

    public static function forget(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
    }

    public static function update(array $values): array
    {
        $state = self::state();
        $changed = [];

        if (($values['logo'] ?? null) === 'own' && ! isset($state['images']['logo'])) {
            throw ValidationException::withMessages(['branding.logo' => 'Add your logo first.']);
        }

        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            $value = $key === 'color' ? strtolower((string) $value) : (string) $value;

            if ($value !== $state[$key]) {
                UIKit::put("brand.{$key}", $value, null, self::DEFAULTS[$key]);
                $changed[] = "brand.{$key}";
            }
        }

        if ($changed !== []) {
            self::forget();
        }

        return $changed;
    }

    public static function cloudOn(): bool
    {
        return self::state()['cloud'] === '1' && BrandImageService::cloudReady();
    }

    public static function image(string $slot, string $variant): ?string
    {
        $state = self::state();
        $meta = $state['images'][$slot] ?? null;
        $path = $meta['files'][$variant]['path'] ?? null;

        if (! $path) {
            return null;
        }

        return ! empty($meta['cdn']) && self::cloudOn()
            ? rescue(fn () => BrandImageService::cloudUrl($path), fn () => url(Storage::url($path)))
            : url(Storage::url($path));
    }

    public static function cover(string $slot): ?array
    {
        $files = self::state()['images'][$slot]['files'] ?? [];

        if (! isset($files['cover'], $files['cover_small'])) {
            return null;
        }

        $src = (string) self::image($slot, 'cover');

        return [
            'src' => $src,
            'srcset' => self::image($slot, 'cover_small').' '.$files['cover_small']['width'].'w, '.$src.' '.$files['cover']['width'].'w',
        ];
    }

    public static function letter(): string
    {
        return mb_strtoupper(mb_substr(trim(WebUiMeta::siteName()), 0, 1));
    }

    public static function avatar(string $url): string
    {
        return str_ends_with($url, '/storage/avatars/default.jpg') ? self::image('avatar', 'avatar') ?? $url : $url;
    }

    public static function iconKey(): ?string
    {
        $state = self::state();

        return match ($state['logo']) {
            'tint' => 'tint:'.$state['color'],
            'letter' => 'letter:'.self::letter().':'.$state['color'],
            default => null,
        };
    }

    public static function icon(string $variant): ?string
    {
        $state = self::state();
        $custom = $variant === 'tab' ? 'favicon' : 'app';

        if (isset($state['images'][$custom])) {
            return self::image($custom, $variant);
        }

        $slot = self::iconSlot();

        return $slot ? self::image($slot, $variant) : null;
    }

    public static function email(): array
    {
        $state = self::state();
        $palette = BrandPalette::make($state['color'], 'buttons');
        $light = $palette['light']['page'];
        $dark = $palette['dark']['page'];
        $slot = isset($state['images']['email']) ? 'email' : self::iconSlot();
        $assets = rtrim((string) config('app.url'), '/').'/img/';
        $mark = match (true) {
            $slot !== null => self::image($slot, 'mail'),
            $state['logo'] === 'none' => null,
            $state['logo'] === 'color' => $assets.'pwa/icon-192.png',
            default => $assets.'email/mark.png',
        };
        $markDark = match (true) {
            $slot === 'logo' => self::image('logo_dark', 'mail') ?? $mark,
            $slot === 'icon' => self::image('icon_dark', 'mail') ?? $mark,
            $slot === null && $mark === $assets.'email/mark.png' => $assets.'email/mark-dark.png',
            default => $mark,
        };
        $file = $slot ? $state['images'][$slot]['files']['mail'] : ['width' => 26, 'height' => 26];

        return [
            'mark' => $mark,
            'mark_dark' => $markDark,
            'width' => max(1, (int) round($file['width'] * 26 / max(1, $file['height']))),
            'round' => $slot === 'logo' && ! empty($state['images']['logo']['round']),
            'name' => $slot !== 'email' || $file['width'] <= $file['height'] * 1.5,
            'button' => $light['primary'],
            'on_button' => $light['on-primary'],
            'link' => $light['accent'],
            'button_dark' => $dark['primary'],
            'on_button_dark' => $dark['on-primary'],
            'link_dark' => $dark['accent'],
        ];
    }

    public static function offlineLogo(): ?string
    {
        $state = self::state();
        $file = $state['images']['logo']['files']['small']['path'] ?? null;

        return match (true) {
            $state['logo'] === 'own' && $file && Storage::exists($file) => 'data:image/'.pathinfo($file, PATHINFO_EXTENSION).';base64,'.base64_encode((string) Storage::get($file)),
            $state['logo'] === 'color' => 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents(public_path('img/pixelfed-icon-color.svg'))),
            default => null,
        };
    }

    public static function frontend(): array
    {
        $state = self::state();
        $own = $state['logo'] === 'own';
        $logo = fn (string $slot) => $own && isset($state['images'][$slot])
            ? ['src' => self::image($slot, 'small'), 'srcset' => self::image($slot, 'small').' 1x, '.self::image($slot, 'large').' 2x', 'round' => ! empty($state['images'][$slot]['round'])]
            : null;
        $wide = $state['images']['wide'] ?? null;
        $palette = BrandPalette::make($state['color'], $state['level']);
        $reads = fn (string $behind) => self::reads($wide['tones'] ?? [], $behind);

        return [
            'name' => WebUiMeta::siteName(),
            'logo' => $state['logo'],
            'letter' => self::letter(),
            'images' => [
                'logo' => $logo('logo'),
                'logo_dark' => $logo('logo_dark'),
                'wide' => $wide ? [
                    'src' => self::image('wide', 'wide'),
                    'width' => $wide['files']['wide']['width'],
                    'height' => $wide['files']['wide']['height'],
                    'page' => array_map(fn (array $scheme) => $reads($scheme['page']['bg']), $palette),
                    'bar' => array_map(fn (array $scheme) => $reads($scheme['bar']['bg'] ?? $scheme['page']['bg']), $palette),
                ] : null,
                'banner' => self::cover('banner'),
                'avatar' => self::image('avatar', 'avatar'),
                'touch' => self::icon('touch'),
            ],
            'theme' => self::themeColors(),
            'bar' => $state['level'] === 'full'
                ? array_map(fn (array $scheme) => BrandPalette::textOn($scheme['bar']['bg']) === '#ffffff', $palette)
                : null,
        ];
    }

    public static function themeColors(): array
    {
        $state = self::state();

        return array_map(fn (array $scheme) => $scheme['bar']['bg'] ?? $scheme['page']['bg'], BrandPalette::make($state['color'], $state['level']));
    }

    public static function css(bool $followSystem = false): string
    {
        $state = self::state();
        $black = $state['color'] === BrandPalette::BLACK;

        if ($black && $state['level'] !== 'full') {
            return '';
        }

        $palette = BrandPalette::make($state['color'], $state['level']);
        $css = '';

        foreach (['light', 'dark'] as $scheme) {
            $root = ! $followSystem && $scheme === 'dark' ? ':root[data-theme=dark]' : ':root';
            ['page' => $page, 'bar' => $bar] = $palette[$scheme];
            $rules = $black ? '' : $root.'{'.self::declarations($page).'}';

            if ($bar) {
                $rules .= $root.' [data-brand-bar]{'.self::declarations($bar).'background-color:var(--color-bg);color:var(--color-ink);border-color:var(--color-bg)}'
                    .$root.' [data-brand-bar] :is([role=menu],[role=dialog],[data-tip]){'.self::declarations($page).'color:var(--color-ink)}';
            }

            $css .= $followSystem && $scheme === 'dark' ? '@media (prefers-color-scheme:dark){'.$rules.'}' : $rules;
        }

        return $css.($palette['light']['page']['primary-edge'] === 'transparent' ? '' : '.bg-primary{box-shadow:inset 0 0 0 1.5px var(--color-primary-edge)}');
    }

    public static function preview(string $color): array
    {
        return [
            'color' => strtolower($color),
            'levels' => collect(BrandPalette::LEVELS)->mapWithKeys(fn (string $level) => [$level => BrandPalette::make($color, $level)])->all(),
            'text' => BrandPalette::textOn($color) === '#ffffff' ? 'light' : 'dark',
            'outlined' => BrandPalette::contrast($color, '#ffffff') < 1.6,
            'red' => BrandPalette::isRed($color),
        ];
    }

    public static function admin(): array
    {
        $state = self::state();
        $shown = ['logo' => 'large', 'logo_dark' => 'large', 'favicon' => 'tab', 'app' => 'app192', 'link' => 'share', 'email' => 'mail', 'wide' => 'wide', 'banner' => 'cover_small', 'login' => 'cover_small', 'avatar' => 'avatar'];

        return [
            'images' => array_map(fn (string $slot) => self::image($slot, $shown[$slot]), array_combine(array_keys($shown), array_keys($shown))),
            'tones' => $state['images']['wide']['tones'] ?? [],
            'round' => ['logo' => ! empty($state['images']['logo']['round']), 'logo_dark' => ! empty($state['images']['logo_dark']['round'])],
            'icon_key' => self::iconKey(),
            'icon_stale' => self::iconKey() !== null && ($state['images']['icon']['key'] ?? null) !== self::iconKey(),
            'cloud' => [
                'ready' => BrandImageService::cloudReady(),
                'on' => self::cloudOn(),
                'host' => BrandImageService::cloudHost(),
                'slots' => array_keys($state['images']),
            ],
            'css' => self::css(),
            'page' => self::frontend(),
        ];
    }

    private static function reads(array $tones, string $behind): bool
    {
        $seen = array_filter($tones, fn (string $tone) => BrandPalette::contrast($tone, $behind) >= 2, ARRAY_FILTER_USE_KEY);

        return array_sum($seen) >= array_sum($tones) * 0.75;
    }

    private static function iconSlot(): ?string
    {
        $state = self::state();

        return match (true) {
            $state['logo'] === 'own' => 'logo',
            self::iconKey() !== null && ($state['images']['icon']['key'] ?? null) === self::iconKey() => 'icon',
            default => null,
        };
    }

    private static function declarations(array $tokens): string
    {
        return implode('', array_map(fn (string $name, string $value) => "--color-{$name}:{$value};", array_keys($tokens), $tokens));
    }
}
