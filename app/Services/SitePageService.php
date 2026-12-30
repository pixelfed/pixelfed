<?php

namespace App\Services;

use App\Models\Page;
use Illuminate\Support\Facades\Cache;
use Stevebauman\Purify\Facades\Purify;

class SitePageService
{
    public const PAGES = [
        'terms' => [
            'slug' => '/site/terms',
            'cache' => 'site:terms',
            'title' => 'Terms of Use',
            'default' => 'site.pages.terms',
        ],
        'privacy' => [
            'slug' => '/site/privacy',
            'cache' => 'site:privacy',
            'title' => 'Privacy Policy',
            'default' => 'site.pages.privacy',
        ],
        'community-guidelines' => [
            'slug' => '/site/kb/community-guidelines',
            'cache' => 'site:help:community-guidelines',
            'title' => 'Community Guidelines',
            'default' => 'site.pages.community-guidelines',
        ],
        'legal-notice' => [
            'slug' => '/site/legal-notice',
            'cache' => 'site:legal-notice',
            'title' => 'Legal Notice',
            'default' => null,
        ],
    ];

    public const PURIFY = [
        'Core.Encoding' => 'utf-8',
        'HTML.Doctype' => 'HTML 4.01 Transitional',
        'HTML.Allowed' => 'h1,h2,h3,h4,h5,h6,p,br,hr,div,span,strong,b,em,i,u,s,del,ins,small,sub,sup,abbr[title],'
            .'blockquote,q,cite,code,pre,address,ul,ol[type|start],li,dl,dt,dd,a[href|title|rel],'
            .'table,caption,thead,tbody,tfoot,tr,th[colspan|rowspan|scope],td[colspan|rowspan]',
        'HTML.ForbiddenElements' => '',
        'CSS.AllowedProperties' => '',
        'AutoFormat.AutoParagraph' => false,
        'AutoFormat.RemoveEmpty' => false,
        'Attr.AllowedRel' => ['noopener', 'noreferrer', 'nofollow'],
        'URI.AllowedSchemes' => ['http' => true, 'https' => true, 'mailto' => true],
        'URI.DisableExternalResources' => true,
    ];

    public static function get(string $key): ?array
    {
        $page = self::PAGES[$key] ?? null;

        if (! $page) {
            return null;
        }

        $stored = self::stored($page['slug'], $page['cache']);

        if ($stored && filled($stored['content'] ?? null)) {
            return [
                'page' => $key,
                'title' => self::title($stored['title'] ?? null) ?: $page['title'],
                'content' => self::clean((string) $stored['content']),
                'custom' => true,
                'updated_at' => $stored['updated_at'] ?? null,
            ];
        }

        if (! $page['default']) {
            return null;
        }

        return [
            'page' => $key,
            'title' => $page['title'],
            'content' => view($page['default'])->render(),
            'custom' => false,
            'updated_at' => null,
        ];
    }

    public static function clean(string $html): string
    {
        return Cache::remember('site:pages:clean:'.sha1($html), now()->addDays(30), function () use ($html) {
            return Purify::config(self::PURIFY)->clean($html);
        });
    }

    protected static function stored(string $slug, string $cacheKey): ?array
    {
        return Cache::remember($cacheKey, now()->addDays(120), function () use ($slug) {
            $page = Page::whereSlug($slug)->whereActive(true)->first();

            if (! $page) {
                return null;
            }

            return [
                'title' => $page->title,
                'content' => $page->content,
                'created_at' => $page->created_at?->format('M d, Y'),
                'updated_at' => $page->updated_at?->toIso8601String(),
            ];
        });
    }

    protected static function title(?string $title): string
    {
        return trim(html_entity_decode(strip_tags((string) $title), ENT_QUOTES | ENT_HTML5));
    }
}
