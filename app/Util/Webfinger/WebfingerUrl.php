<?php

namespace App\Util\Webfinger;

use App\Services\Federation\FederationPolicy;
use App\Util\Lexer\Nickname;

class WebfingerUrl
{
    public static function get($url)
    {
        $n = Nickname::normalizeProfileUrl($url);
        if (! $n || ! isset($n['domain'], $n['username'])) {
            return false;
        }
        if (! FederationPolicy::allows($n['domain'])) {
            return false;
        }

        return 'https://'.$n['domain'].'/.well-known/webfinger?resource=acct:'.$n['username'].'@'.$n['domain'];
    }

    public static function generateWebfingerUrl($url): string
    {
        $url = Nickname::normalizeProfileUrl($url);
        $domain = $url['domain'];
        $username = $url['username'];
        $path = "https://{$domain}/.well-known/webfinger?resource=acct:{$username}@{$domain}";

        return $path;
    }
}
