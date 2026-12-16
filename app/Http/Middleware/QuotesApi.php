<?php

namespace App\Http\Middleware;

use App\Services\LocalOnlyService;
use App\Services\QuotePostService;
use App\Services\RemoteVideos\RemoteVideoService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class QuotesApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('pf_quotes', true);

        $response = $next($request);

        if (! $response instanceof JsonResponse || ! $response->isSuccessful()) {
            return $response;
        }

        $viewer = $request->user()?->profile_id;
        $viewer = $viewer ? (int) $viewer : null;

        $response->setData(self::walk($response->getData(true), $viewer));

        $link = $response->headers->get('Link');

        if (is_string($link) && $link !== '') {
            $response->headers->set('Link', (string) preg_replace('#/api/v1/#', '/api/v1.2/', $link));
        }

        return $response;
    }

    public static function walk(mixed $data, ?int $viewer): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        if (array_is_list($data)) {
            return array_map(fn ($item) => self::item($item, $viewer), $data);
        }

        if (self::isStatus($data)) {
            return self::item($data, $viewer);
        }

        foreach (['data', 'posts', 'pinned'] as $key) {
            if (isset($data[$key]) && is_array($data[$key]) && array_is_list($data[$key])) {
                $data[$key] = array_map(fn ($item) => self::item($item, $viewer), $data[$key]);
            }
        }

        return $data;
    }

    protected static function item(mixed $item, ?int $viewer): mixed
    {
        if (! is_array($item)) {
            return $item;
        }

        if (self::isStatus($item)) {
            return LocalOnlyService::decorate(RemoteVideoService::decorate(QuotePostService::decorate($item, $viewer)));
        }

        if (isset($item['status']) && is_array($item['status']) && self::isStatus($item['status'])) {
            $item['status'] = LocalOnlyService::decorate(RemoteVideoService::decorate(QuotePostService::decorate($item['status'], $viewer)));
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected static function isStatus(array $item): bool
    {
        return isset($item['id'], $item['account']) && array_key_exists('content', $item) && array_key_exists('media_attachments', $item);
    }
}
