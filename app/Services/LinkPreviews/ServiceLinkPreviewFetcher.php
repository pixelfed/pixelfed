<?php

namespace App\Services\LinkPreviews;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

class ServiceLinkPreviewFetcher implements LinkPreviewFetcher
{
    public function __construct(
        protected string $endpoint,
        protected string $key,
        protected ?string $callback = null,
    ) {}

    public function fetch(string $url): LinkPreviewResult
    {
        try {
            $response = Http::withToken($this->key)
                ->withUserAgent(LocalLinkPreviewFetcher::userAgent())
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->post(rtrim($this->endpoint, '/').'/v1/previews', array_filter([
                    'url' => $url,
                    'callback' => $this->callback,
                ]));
        } catch (ConnectionException) {
            return LinkPreviewResult::failed(LinkPreviewResult::TIMEOUT);
        } catch (Throwable) {
            return LinkPreviewResult::failed(LinkPreviewResult::HTTP_ERROR);
        }

        return $this->result($response);
    }

    public function result(Response $response): LinkPreviewResult
    {
        if ($response->status() === 429) {
            return LinkPreviewResult::later((int) ($response->header('Retry-After') ?: 30));
        }

        $data = $response->json();

        if ($response->status() === 422) {
            return LinkPreviewResult::failed(is_array($data) && is_string($data['error'] ?? null) ? $data['error'] : LinkPreviewResult::INVALID_URL);
        }

        if (! $response->successful() || ! is_array($data)) {
            return LinkPreviewResult::failed(LinkPreviewResult::HTTP_ERROR);
        }

        return $this->preview($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function preview(array $data): LinkPreviewResult
    {
        $state = $data['state'] ?? null;

        if ($state === 'pending') {
            return LinkPreviewResult::later((int) ($data['retry_after'] ?? 5));
        }

        if ($state !== 'ready') {
            return LinkPreviewResult::failed(is_string($data['error'] ?? null) ? $data['error'] : LinkPreviewResult::HTTP_ERROR);
        }

        $image = is_array($data['image'] ?? null) ? $data['image'] : [];

        return new LinkPreviewResult(
            title: $this->string($data['title'] ?? null),
            description: $this->string($data['description'] ?? null),
            siteName: $this->string($data['site_name'] ?? null),
            imageUrl: $this->string($image['url'] ?? null),
            activitypub: $this->string($data['activitypub'] ?? null),
            maxAge: $this->maxAge($data['expires_at'] ?? null),
        );
    }

    protected function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    protected function maxAge(mixed $expires): ?int
    {
        if (! is_string($expires)) {
            return null;
        }

        try {
            return max(0, (int) now()->diffInSeconds(Carbon::parse($expires), false));
        } catch (Throwable) {
            return null;
        }
    }
}
