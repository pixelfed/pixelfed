<?php

namespace App\Services\LinkPreviews;

interface LinkPreviewFetcher
{
    public function fetch(string $url): LinkPreviewResult;
}
