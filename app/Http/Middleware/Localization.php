<?php

namespace App\Http\Middleware;

use App\Util\Localization\Localization as LocaleUtil;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class Localization
{
    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (Session::has('locale')) {
            app()->setLocale(Session::get('locale'));
        } elseif (! $request->user() && ($locale = $this->negotiate($request))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }

    protected function negotiate(Request $request): ?string
    {
        $header = (string) $request->header('Accept-Language', '');
        if ($header === '') {
            return null;
        }

        $supported = [];
        foreach (LocaleUtil::languages() as $code) {
            $supported[strtolower(str_replace('_', '-', $code))] = $code;
        }

        $candidates = [];
        foreach (explode(',', $header) as $i => $part) {
            $pieces = explode(';', trim($part));
            $tag = strtolower(trim($pieces[0]));
            if ($tag === '' || $tag === '*') {
                continue;
            }
            $q = 1.0;
            foreach (array_slice($pieces, 1) as $param) {
                $param = trim($param);
                if (str_starts_with($param, 'q=')) {
                    $q = (float) substr($param, 2);
                }
            }
            if ($q > 0) {
                $candidates[] = [$tag, $q, $i];
            }
        }

        usort($candidates, fn ($a, $b) => $b[1] <=> $a[1] ?: $a[2] <=> $b[2]);

        foreach ($candidates as [$tag]) {
            if (isset($supported[$tag])) {
                return $supported[$tag];
            }
            $primary = explode('-', $tag)[0];
            foreach ($supported as $key => $code) {
                if (explode('-', $key)[0] === $primary) {
                    return $code;
                }
            }
        }

        return null;
    }
}
