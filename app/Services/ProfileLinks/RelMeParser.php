<?php

namespace App\Services\ProfileLinks;

use App\Services\LinkPreviews\LinkPreviewParser;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Throwable;

class RelMeParser extends LinkPreviewParser
{
    public const int MAX_LINKS = 200;

    public function links(string $html, string $url, ?string $contentType = null): array
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $doc->loadHTML('<?xml encoding="UTF-8">'.$this->utf8($html, $contentType), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        } catch (Throwable) {
            return [];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $nodes = (new DOMXPath($doc))->query('//a[@rel and @href] | //link[@rel and @href]') ?: [];
        $out = [];

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $rels = preg_split('/\s+/', strtolower(trim($node->getAttribute('rel')))) ?: [];

            if (! in_array('me', $rels, true)) {
                continue;
            }

            $href = $this->absolute($url, $node->getAttribute('href'));

            if ($href) {
                $out[$href] = true;
            }

            if (count($out) >= self::MAX_LINKS) {
                break;
            }
        }

        return array_keys($out);
    }
}
