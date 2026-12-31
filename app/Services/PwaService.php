<?php

namespace App\Services;

class PwaService
{
    const BACKGROUND = '#ffffff';

    const DESCRIPTION = 'Federated photo sharing';

    /**
     * @return array<string, mixed>
     */
    public static function manifest(): array
    {
        $name = WebUiMeta::siteName();

        return [
            'id' => '/',
            'name' => $name,
            'short_name' => $name,
            'description' => self::description(),
            'lang' => str_replace('_', '-', app()->getLocale()),
            'dir' => 'ltr',
            'start_url' => '/?source=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => self::BACKGROUND,
            'theme_color' => BrandingService::themeColors()['light'],
            'categories' => ['social', 'photo'],
            'prefer_related_applications' => false,
            'icons' => [
                self::icon('icon-192.png', 192, 'any', 'app192'),
                self::icon('icon-512.png', 512, 'any', 'app512'),
                self::icon('maskable-192.png', 192, 'maskable', 'mask192'),
                self::icon('maskable-512.png', 512, 'maskable', 'mask512'),
            ],
            'shortcuts' => [
                ['name' => 'New post', 'url' => '/compose', 'description' => 'Share a photo or video'],
                ['name' => 'Notifications', 'url' => '/notifications', 'description' => 'Keep up with your interactions'],
                ['name' => 'Messages', 'url' => '/messages', 'description' => 'Talk with people directly'],
                ['name' => 'Search', 'url' => '/search', 'description' => 'Find posts, people and tags'],
                ['name' => 'Settings', 'url' => '/settings', 'description' => 'Go to your account settings'],
            ],
            'share_target' => [
                'action' => '/share-target',
                'method' => 'POST',
                'enctype' => 'multipart/form-data',
                'params' => [
                    'title' => 'title',
                    'text' => 'text',
                    'url' => 'url',
                    'files' => [
                        ['name' => 'media', 'accept' => ['image/*', 'video/*']],
                    ],
                ],
            ],
            'launch_handler' => ['client_mode' => ['navigate-existing', 'auto']],
        ];
    }

    public static function description(): string
    {
        foreach (['app.short_description', 'app.description'] as $key) {
            $value = config_cache($key);
            $text = is_string($value) ? trim(preg_replace('/\s+/', ' ', strip_tags($value)) ?? '') : '';
            if ($text !== '') {
                return mb_strimwidth($text, 0, 300, '…');
            }
        }

        return self::DESCRIPTION;
    }

    /**
     * @return array{src: string, sizes: string, type: string, purpose: string}
     */
    protected static function icon(string $file, int $size, string $purpose, string $variant): array
    {
        return [
            'src' => BrandingService::icon($variant) ?? '/img/pwa/'.$file,
            'sizes' => $size.'x'.$size,
            'type' => 'image/png',
            'purpose' => $purpose,
        ];
    }
}
