<?php

namespace App\Support;

final class PageMeta
{
    /**
     * @param  array<string, string>  $properties
     * @param  list<array{rel: string, href: string, type?: string, title?: string}>  $links
     */
    public function __construct(
        public readonly string $title,
        public readonly string $siteName,
        public readonly ?string $ogTitle = null,
        public readonly ?string $description = null,
        public readonly ?string $canonical = null,
        public readonly string $type = 'website',
        public readonly ?string $image = null,
        public readonly ?string $imageAlt = null,
        public readonly string $card = 'summary',
        public readonly ?string $robots = null,
        public readonly array $properties = [],
        public readonly array $links = [],
    ) {}
}
