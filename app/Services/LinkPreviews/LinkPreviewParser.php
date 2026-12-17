<?php

namespace App\Services\LinkPreviews;

use DOMDocument;
use DOMElement;
use DOMXPath;
use League\Uri\BaseUri;
use Throwable;

class LinkPreviewParser
{
    protected const array TITLE = ['og:title', 'twitter:title'];

    protected const array DESCRIPTION = ['og:description', 'twitter:description', 'description'];

    protected const array SITE = ['og:site_name', 'application-name'];

    protected const array IMAGE = ['og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src'];

    public function parse(string $html, string $url, ?string $contentType = null): LinkPreviewResult
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $doc->loadHTML('<?xml encoding="UTF-8">'.$this->utf8($html, $contentType), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        } catch (Throwable) {
            return LinkPreviewResult::failed(LinkPreviewResult::NO_METADATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($doc);
        $meta = $this->meta($xpath);
        $titleNode = ($xpath->query('//title') ?: null)?->item(0);

        $title = $this->text($this->first($meta, self::TITLE) ?? $titleNode?->textContent, 300);
        $description = $this->text($this->first($meta, self::DESCRIPTION), 500);

        if ($title === null && $description === null) {
            return LinkPreviewResult::failed(LinkPreviewResult::NO_METADATA);
        }

        $image = $this->first($meta, self::IMAGE) ?? $this->link($xpath, 'image_src');

        return new LinkPreviewResult(
            title: $title,
            description: $description,
            siteName: $this->text($this->first($meta, self::SITE), 120),
            imageUrl: $image ? $this->absolute($url, $image) : null,
            activitypub: ($alternate = $this->link($xpath, 'alternate', 'application/activity+json')) ? $this->absolute($url, $alternate) : null,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function meta(DOMXPath $xpath): array
    {
        $found = [];

        foreach ($xpath->query('//meta[@content]') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $key = strtolower(trim($node->getAttribute('property') ?: $node->getAttribute('name')));

            if ($key !== '' && ! isset($found[$key]) && trim($node->getAttribute('content')) !== '') {
                $found[$key] = $node->getAttribute('content');
            }
        }

        return $found;
    }

    /**
     * @param  array<string, string>  $meta
     * @param  list<string>  $keys
     */
    protected function first(array $meta, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($meta[$key])) {
                return $meta[$key];
            }
        }

        return null;
    }

    protected function link(DOMXPath $xpath, string $rel, ?string $type = null): ?string
    {
        foreach ($xpath->query('//link[@href]') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $rels = preg_split('/\s+/', strtolower(trim($node->getAttribute('rel')))) ?: [];
            $mime = strtolower(trim(explode(';', $node->getAttribute('type'))[0]));

            if (in_array($rel, $rels, true) && ($type === null || $mime === $type)) {
                return trim($node->getAttribute('href'));
            }
        }

        return null;
    }

    protected function text(?string $value, int $limit): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $value));

        if ($value === '') {
            return null;
        }

        return mb_strlen($value) > $limit ? rtrim(mb_substr($value, 0, $limit - 1)).'…' : $value;
    }

    protected function absolute(string $base, string $href): ?string
    {
        $href = trim($href);

        if ($href === '' || preg_match('/[\x00-\x20\x7f]/', $href)) {
            return null;
        }

        try {
            $resolved = (string) BaseUri::from($base)->resolve($href);
        } catch (Throwable) {
            return null;
        }

        $resolved = (string) preg_replace('~^http://~i', 'https://', $resolved);

        return str_starts_with(strtolower($resolved), 'https://') ? $resolved : null;
    }

    protected function utf8(string $html, ?string $contentType): string
    {
        $charset = null;

        if ($contentType && preg_match('/charset=["\']?([\w.:-]+)/i', $contentType, $match)) {
            $charset = $match[1];
        } elseif (preg_match('/<meta[^>]+charset=["\']?([\w.:-]+)/i', substr($html, 0, 4096), $match)) {
            $charset = $match[1];
        }

        if ($charset && strcasecmp($charset, 'utf-8') !== 0 && strcasecmp($charset, 'utf8') !== 0) {
            try {
                $html = mb_convert_encoding($html, 'UTF-8', $charset);
            } catch (Throwable) {
                return $html;
            }
        }

        return (string) preg_replace('/(<meta[^>]+charset=["\']?)[\w.:-]+/i', '${1}utf-8', $html);
    }
}
