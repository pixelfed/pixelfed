<?php

namespace App\Services\LinkPreviews;

final readonly class LinkPreviewResult
{
    public const string INVALID_URL = 'invalid_url';

    public const string BLOCKED_HOST = 'blocked_host';

    public const string UNSUPPORTED_TYPE = 'unsupported_type';

    public const string TOO_LARGE = 'too_large';

    public const string TIMEOUT = 'timeout';

    public const string HTTP_ERROR = 'http_error';

    public const string GONE = 'gone';

    public const string NO_METADATA = 'no_metadata';

    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?string $siteName = null,
        public ?string $imageUrl = null,
        public ?string $activitypub = null,
        public ?int $maxAge = null,
        public ?string $error = null,
        public ?int $retryAfter = null,
    ) {}

    public static function failed(string $error): self
    {
        return new self(error: $error);
    }

    public static function later(int $seconds): self
    {
        return new self(retryAfter: max(1, min($seconds, 300)));
    }

    public function ok(): bool
    {
        return $this->error === null && $this->retryAfter === null;
    }
}
