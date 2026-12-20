<?php

namespace App\Http\Middleware;

use App\Util\Localization\Localization as LocalizationUtil;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

class Localization
{
    /**
     * Locale to use when a visitor's language only matches by its base
     * language and we have more than one variant of it.
     *
     * @var array<string, string>
     */
    protected const PREFERRED_VARIANTS = [
        'en' => 'en-US',
        'no' => 'nb-NO',
        'sr' => 'sr-Latn',
        'zh' => 'zh-CN',
    ];

    /**
     * Chinese regions and scripts written in Traditional characters.
     *
     * @var array<int, string>
     */
    protected const TRADITIONAL_CHINESE = ['hant', 'tw', 'hk', 'mo'];

    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (Session::has('locale')) {
            app()->setLocale(LocalizationUtil::normalizeLocale(Session::get('locale')));

            return $next($request);
        }

        if ($request->user()) {
            return $next($request);
        }

        if ($locale = $this->negotiate((string) $request->header('Accept-Language', ''))) {
            app()->setLocale($locale);
        }

        $response = $next($request);

        if ($response instanceof Response) {
            $response->setVary('Accept-Language', false);
        }

        return $response;
    }

    /**
     * Pick the best supported locale for an Accept-Language header.
     */
    protected function negotiate(string $header): ?string
    {
        if (trim($header) === '') {
            return null;
        }

        $supported = [];
        foreach (LocalizationUtil::languages() as $code) {
            $supported[strtolower($code)] = $code;
        }

        foreach ($this->parse($header) as $tag) {
            if ($match = $this->match($tag, $supported)) {
                return $match;
            }
        }

        return null;
    }

    /**
     * Language tags from the header, best first. Tags refused with q=0 and
     * the "*" wildcard are dropped.
     *
     * @return array<int, string>
     */
    protected function parse(string $header): array
    {
        $tags = [];

        foreach (explode(',', $header) as $position => $part) {
            $pieces = explode(';', $part);
            $tag = strtolower(str_replace('_', '-', trim($pieces[0])));

            if ($tag === '' || $tag === '*' || ! preg_match('/^[a-z]{1,8}(-[a-z0-9]{1,8})*$/', $tag)) {
                continue;
            }

            $quality = 1.0;
            foreach (array_slice($pieces, 1) as $param) {
                if (preg_match('/^\s*q\s*=\s*([01](\.\d{0,3})?)\s*$/i', $param, $q)) {
                    $quality = (float) $q[1];
                }
            }

            if ($quality > 0) {
                $tags[] = [$tag, $quality, $position];
            }
        }

        usort($tags, fn ($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]);

        return array_column($tags, 0);
    }

    /**
     * @param  array<string, string>  $supported  Lowercased code => code.
     */
    protected function match(string $tag, array $supported): ?string
    {
        $subtags = explode('-', $tag);

        // Exact match, then drop subtags from the end: sr-latn-rs -> sr-latn.
        for ($length = count($subtags); $length > 0; $length--) {
            $candidate = implode('-', array_slice($subtags, 0, $length));
            if (isset($supported[$candidate])) {
                return $supported[$candidate];
            }
        }

        $base = $subtags[0];

        if ($base === 'zh' && array_intersect(array_slice($subtags, 1), self::TRADITIONAL_CHINESE)) {
            return $supported['zh-tw'] ?? null;
        }

        $preferred = self::PREFERRED_VARIANTS[$base] ?? null;
        if ($preferred !== null && isset($supported[strtolower($preferred)])) {
            return $supported[strtolower($preferred)];
        }

        foreach ($supported as $key => $code) {
            if (explode('-', $key)[0] === $base) {
                return $code;
            }
        }

        return null;
    }
}
