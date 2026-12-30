<?php

namespace App\Console\Commands\Concerns;

use App\Util\ActivityPub\Helpers;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use League\Uri\BaseUri;
use RuntimeException;

trait ChecksRemoteUrls
{
    protected function headRemote(string $url, int $tries = 1): Response
    {
        for ($hop = 0; $hop <= 5; $hop++) {
            $valid = Helpers::validateUrl($url);
            $options = $valid ? Helpers::pinnedOptions($valid) : null;

            if (! $options) {
                throw new RuntimeException('blocked or unresolvable url: '.$url);
            }

            $res = Http::withOptions($options)
                ->timeout(10)
                ->retry($tries, 100, throw: false)
                ->head($valid);

            $location = trim((string) $res->header('Location'));

            if (! $res->redirect() || $location === '') {
                return $res;
            }

            $url = (string) BaseUri::from($valid)->resolve($location);
        }

        throw new RuntimeException('too many redirects');
    }
}
