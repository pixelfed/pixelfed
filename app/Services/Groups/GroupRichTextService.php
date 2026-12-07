<?php

namespace App\Services\Groups;

use App\Federation\ActivityBuilders\GroupActivityBuilder;
use App\Models\Group;
use App\Models\Profile;
use App\Services\Groups\Markdown\UrlAutolinkExtension;
use DOMDocument;
use DOMNode;
use DOMText;
use DOMXPath;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\MarkdownConverter;
use Stevebauman\Purify\Facades\Purify;
use Throwable;

class GroupRichTextService
{
    const MAX_IMAGES = 10;

    const MAX_MENTIONS = 20;

    const PURIFY = [
        'Core.Encoding' => 'utf-8',
        'HTML.Doctype' => 'HTML 4.01 Transitional',
        'HTML.Allowed' => 'a[href|rel|class],p,br,span[class],strong,b,em,i,u,s,del,strike,code,pre,blockquote,ul,ol[start],li,h1,h2,h3,h4,h5,h6,hr',
        'HTML.ForbiddenElements' => '',
        'CSS.AllowedProperties' => '',
        'AutoFormat.AutoParagraph' => false,
        'AutoFormat.RemoveEmpty' => false,
        'Attr.AllowedClasses' => ['h-card', 'u-url', 'mention', 'hashtag', 'invisible', 'ellipsis'],
        'Attr.AllowedRel' => ['noreferrer', 'noopener', 'nofollow', 'tag'],
        'HTML.TargetBlank' => true,
        'HTML.Nofollow' => true,
        'URI.DefaultScheme' => 'https',
        'URI.DisableExternalResources' => true,
        'URI.DisableResources' => true,
        'URI.AllowedSchemes' => ['http' => true, 'https' => true],
    ];

    const PATTERN = '/(?<![\w@\/.])@([A-Za-z0-9_][A-Za-z0-9_.-]{0,63})(?:@([A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+))?|(?<![\p{L}\p{N}_&\/#])#([\p{L}\p{N}_]{1,64})/u';

    public static function sanitize(?string $html): ?string
    {
        if (! is_string($html) || trim($html) === '') {
            return null;
        }

        $clean = trim((string) Purify::config(self::PURIFY)->clean($html));

        return $clean === '' || trim(strip_tags($clean)) === '' ? null : $clean;
    }

    /**
     * @return array<int, array{url: string, name: string|null}>
     */
    public static function images(?string $html): array
    {
        if (! is_string($html) || stripos($html, '<img') === false) {
            return [];
        }

        $out = [];

        foreach (self::dom($html)->getElementsByTagName('img') as $img) {
            $src = trim($img->getAttribute('src'));
            $alt = trim($img->getAttribute('alt'));

            if (! str_starts_with(strtolower($src), 'https://') || filter_var($src, FILTER_VALIDATE_URL) === false) {
                continue;
            }

            $out[$src] = ['url' => $src, 'name' => $alt !== '' ? mb_substr($alt, 0, 1500) : null];

            if (count($out) >= self::MAX_IMAGES) {
                break;
            }
        }

        return array_values($out);
    }

    /**
     * @return array{html: string, mentions: array<int, Profile>, tags: array<int, string>}
     */
    public static function render(Group $group, string $text): array
    {
        $text = trim(str_replace("\r\n", "\n", $text));

        if ($text === '') {
            return ['html' => '', 'mentions' => [], 'tags' => []];
        }

        try {
            $html = (string) self::converter()->convert($text);
        } catch (Throwable) {
            $html = '<p>'.nl2br(e($text), false).'</p>';
        }

        $doc = self::dom($html);
        $mentions = [];
        $tags = [];

        foreach ((new DOMXPath($doc))->query('//text()[not(ancestor::a) and not(ancestor::code) and not(ancestor::pre)]') ?: [] as $node) {
            if ($node instanceof DOMText) {
                self::linkText($group, $doc, $node, $mentions, $tags);
            }
        }

        $body = $doc->getElementsByTagName('body')->item(0);
        $out = '';

        if ($body) {
            foreach ($body->childNodes as $child) {
                $out .= $doc->saveHTML($child);
            }
        }

        return [
            'html' => self::sanitize($out) ?? '',
            'mentions' => array_values($mentions),
            'tags' => array_values(array_unique($tags)),
        ];
    }

    protected static function converter(): MarkdownConverter
    {
        static $converter = null;

        if ($converter === null) {
            $environment = new Environment([
                'html_input' => 'escape',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 10,
                'renderer' => ['soft_break' => "<br />\n"],
            ]);
            $environment->addExtension(new CommonMarkCoreExtension);
            $environment->addExtension(new UrlAutolinkExtension);
            $environment->addExtension(new StrikethroughExtension);
            $converter = new MarkdownConverter($environment);
        }

        return $converter;
    }

    public static function rendered(Group $group, ?string $text): ?string
    {
        $html = self::render($group, (string) $text)['html'];

        return $html !== '' ? $html : null;
    }

    /**
     * @param  array<string, Profile>  $mentions
     * @param  array<int, string>  $tags
     */
    protected static function linkText(Group $group, DOMDocument $doc, DOMText $node, array &$mentions, array &$tags): void
    {
        $text = $node->wholeText;

        if (! str_contains($text, '@') && ! str_contains($text, '#')) {
            return;
        }

        if (! preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }

        $fragment = $doc->createDocumentFragment();
        $cursor = 0;

        foreach ($matches as $match) {
            [$whole, $offset] = $match[0];
            $link = self::link($group, $doc, $match, $mentions, $tags);

            if ($link === null) {
                continue;
            }

            if ($offset > $cursor) {
                $fragment->appendChild($doc->createTextNode(substr($text, $cursor, $offset - $cursor)));
            }

            $fragment->appendChild($link);
            $cursor = $offset + strlen($whole);
        }

        if ($cursor === 0) {
            return;
        }

        if ($cursor < strlen($text)) {
            $fragment->appendChild($doc->createTextNode(substr($text, $cursor)));
        }

        $node->parentNode?->replaceChild($fragment, $node);
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $match
     * @param  array<string, Profile>  $mentions
     * @param  array<int, string>  $tags
     */
    protected static function link(Group $group, DOMDocument $doc, array $match, array &$mentions, array &$tags): ?DOMNode
    {
        $tag = $match[3][0] ?? '';

        if ($tag !== '') {
            $tags[] = Str::lower($tag);
            $a = $doc->createElement('a', '#'.$tag);
            $a->setAttribute('href', GroupActivityBuilder::localUrl($group, '/topics/'.rawurlencode(Str::lower($tag))));
            $a->setAttribute('class', 'hashtag');
            $a->setAttribute('rel', 'tag');

            return $a;
        }

        $name = $match[1][0] ?? '';
        $host = $match[2][0] ?? '';
        $profile = count($mentions) < self::MAX_MENTIONS ? self::profile($name, $host) : null;

        if (! $profile) {
            return null;
        }

        $url = (string) $profile->permalink();
        $mentions[$url] = $profile;

        $span = $doc->createElement('span');
        $span->setAttribute('class', 'h-card');
        $a = $doc->createElement('a', '@');
        $a->setAttribute('href', $url);
        $a->setAttribute('class', 'u-url mention');
        $a->appendChild($doc->createElement('span', $name));
        $span->appendChild($a);

        return $span;
    }

    protected static function profile(string $name, string $host): ?Profile
    {
        $local = (string) config('pixelfed.domain.app');

        if ($host === '' || strtolower($host) === strtolower($local)) {
            return Profile::query()->whereNull('domain')->whereNull('status')->where('username', $name)->first();
        }

        return Profile::query()->whereNull('status')->where('username', '@'.$name.'@'.strtolower($host))->first();
    }

    protected static function dom(string $html): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $doc;
    }
}
