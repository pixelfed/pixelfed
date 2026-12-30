<?php

namespace App\Services\ProfileLinks;

use App\Services\LinkPreviews\LocalLinkPreviewFetcher;

class RelMeFetcher extends LocalLinkPreviewFetcher
{
    public const int MAX_BYTES = 2097152;

    public function page(string $url): array|string
    {
        return $this->download($url);
    }
}
