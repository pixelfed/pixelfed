<?php

namespace App\Services\Groups;

class GroupDraftCheckService
{
    public const MAX_ISSUES = 20;

    private const MARKERS = ['**', '__', '~~'];

    private const LIST_ITEM = '/^ {0,3}(?:[-+*]|\d{1,9}[.)])[ \t]+\S/';

    private const BROKEN_ITEM = '/^( {0,3})(-(?![-\s\d])|\+(?![+\s\d])|\d{1,9}[.)](?=\p{L}))/u';

    private const HEADING = '/^( {0,3})(#{2,6})(?=[^\s#])/';

    private const FENCE = '/^ {0,3}(`{3,}|~{3,})/';

    private const LINK_OPEN = '/(?<!!)\[[^\[\]\n]{1,200}\]\([^()\s]*(?=\s|$)/';

    private const LINK_SPACE = '/(?<!!)\[[^\[\]\n]{1,200}\]( )\(https?:\/\/[^()\s]+\)/';

    private const IMAGE = '/!\[[^\]\n]*\]\([^)\n]*\)/';

    public static function issues(string $text, string $html): array
    {
        $text = str_replace("\r\n", "\n", $text);

        if (trim($text) === '') {
            return [];
        }

        [$code, $open] = self::mask($text);
        $plain = self::maskLinks($code);
        $visible = self::visible($html);

        $issues = [
            ...self::fence($text, $open),
            ...self::unpaired($plain, $visible),
            ...self::links($code, $visible),
            ...self::lines($code),
            ...self::images($code),
        ];

        usort($issues, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return array_map(fn (array $issue) => self::chars($text, $issue), array_slice($issues, 0, self::MAX_ISSUES));
    }

    public static function mentions(string $text): array
    {
        $text = str_replace("\r\n", "\n", $text);

        if (! str_contains($text, '@') && ! str_contains($text, '!')) {
            return [];
        }

        $plain = self::maskWholeLinks(self::maskLinks(self::mask($text)[0]));

        if (! preg_match_all(GroupRichTextService::PATTERN, $plain, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $found = [];

        foreach ($matches as $match) {
            if (($match[1][1] ?? -1) >= 0) {
                $found[] = self::chars($text, [
                    'kind' => 'user',
                    'name' => $match[1][0],
                    'host' => ($match[2][1] ?? -1) >= 0 ? strtolower($match[2][0]) : null,
                    'text' => $match[0][0],
                    'start' => $match[0][1],
                    'end' => $match[0][1] + strlen($match[0][0]),
                ]);
            } elseif (($match[4][1] ?? -1) >= 0) {
                $found[] = self::chars($text, [
                    'kind' => 'group',
                    'name' => $match[4][0],
                    'host' => ($match[5][1] ?? -1) >= 0 ? strtolower($match[5][0]) : null,
                    'text' => $match[0][0],
                    'start' => $match[0][1],
                    'end' => $match[0][1] + strlen($match[0][0]),
                ]);
            }
        }

        return $found;
    }

    protected static function mask(string $text): array
    {
        $out = [];
        $open = null;
        $offset = 0;

        foreach (explode("\n", $text) as $line) {
            $length = strlen($line);

            if ($open !== null) {
                if (preg_match('/^ {0,3}'.preg_quote($open['char'], '/').'{'.$open['size'].',}\s*$/', $line)) {
                    $open = null;
                }
                $out[] = str_repeat(' ', $length);
            } elseif (preg_match(self::FENCE, $line, $fence, PREG_OFFSET_CAPTURE)) {
                $open = [
                    'char' => $fence[1][0][0],
                    'size' => strlen($fence[1][0]),
                    'text' => $fence[1][0],
                    'start' => $offset + $fence[1][1],
                    'end' => $offset + $fence[1][1] + strlen($fence[1][0]),
                ];
                $out[] = str_repeat(' ', $length);
            } else {
                $out[] = self::maskCode($line);
            }

            $offset += $length + 1;
        }

        return [implode("\n", $out), $open];
    }

    protected static function maskCode(string $line): string
    {
        $line = preg_replace_callback('/\\\\[!-\/:-@\[-`{-~]/', fn (array $m) => '  ', $line) ?? $line;

        if (! str_contains($line, '`') || ! preg_match_all('/`+/', $line, $runs, PREG_OFFSET_CAPTURE)) {
            return $line;
        }

        $runs = $runs[0];
        $count = count($runs);

        for ($i = 0; $i < $count; $i++) {
            $size = strlen($runs[$i][0]);

            for ($j = $i + 1; $j < $count; $j++) {
                if (strlen($runs[$j][0]) === $size) {
                    $start = $runs[$i][1];
                    $end = $runs[$j][1] + $size;
                    $line = substr_replace($line, str_repeat(' ', $end - $start), $start, $end - $start);
                    $i = $j;
                    break;
                }
            }
        }

        return $line;
    }

    protected static function maskLinks(string $text): string
    {
        $text = preg_replace_callback('/\]\([^()\s]*\)/', fn (array $m) => ']('.str_repeat(' ', strlen($m[0]) - 3).')', $text) ?? $text;

        return preg_replace_callback('/<https?:\/\/[^\s>]+>|https?:\/\/[^\s<]+/i', fn (array $m) => str_repeat(' ', strlen($m[0])), $text) ?? $text;
    }

    protected static function maskWholeLinks(string $text): string
    {
        return preg_replace_callback('/\[[^\[\]\n]*\]\(\s*\)/', fn (array $m) => str_repeat(' ', strlen($m[0])), $text) ?? $text;
    }

    protected static function visible(string $html): string
    {
        $html = preg_replace('/<(pre|code)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected static function fence(string $text, ?array $open): array
    {
        if ($open === null) {
            return [];
        }

        $end = strlen($text);

        return [[
            'kind' => 'fence',
            'marker' => $open['text'],
            'text' => $open['text'],
            'start' => $open['start'],
            'end' => $open['end'],
            'fix' => ['start' => $end, 'end' => $end, 'text' => "\n".$open['text']],
        ]];
    }

    protected static function unpaired(string $plain, string $visible): array
    {
        $issues = [];

        foreach (self::blocks($plain) as [$offset, $block]) {
            foreach (self::MARKERS as $marker) {
                if (! str_contains($visible, $marker) || ! str_contains($block, $marker)) {
                    continue;
                }

                preg_match_all('/'.preg_quote($marker, '/').'/', $block, $found, PREG_OFFSET_CAPTURE);
                $hits = [];

                foreach ($found[0] as [$match, $at]) {
                    $before = $at > 0 ? $block[$at - 1] : ' ';
                    $after = $block[$at + strlen($marker)] ?? ' ';

                    if (ctype_space($before) && ctype_space($after)) {
                        continue;
                    }

                    if ($marker === '__' && ctype_alnum($before) && ctype_alnum($after)) {
                        continue;
                    }

                    $hits[] = ['at' => $at, 'opens' => ! ctype_space($after)];
                }

                if (count($hits) % 2 === 0) {
                    continue;
                }

                $openers = array_values(array_filter($hits, fn (array $hit) => $hit['opens']));
                $pick = $openers ? end($openers) : end($hits);
                $issues[] = self::span($block, $offset, $pick['at'], $marker, 'unpaired');
            }

            if (str_contains($visible, '`') && preg_match('/`+/', $block, $tick, PREG_OFFSET_CAPTURE)) {
                $issues[] = self::span($block, $offset, $tick[0][1], $tick[0][0], 'unpaired');
            }
        }

        return $issues;
    }

    protected static function span(string $block, int $offset, int $at, string $marker, string $kind): array
    {
        $tail = substr($block, $at + strlen($marker));
        preg_match('/^\S{0,24}/u', $tail, $word);
        $text = $marker.($word[0] ?? '');

        return [
            'kind' => $kind,
            'marker' => $marker,
            'text' => $text,
            'start' => $offset + $at,
            'end' => $offset + $at + strlen($text),
            'fix' => null,
        ];
    }

    protected static function blocks(string $text): array
    {
        $blocks = [];
        $current = null;
        $offset = 0;

        foreach (explode("\n", $text) as $line) {
            $starts = trim($line) === '' || preg_match(self::LIST_ITEM, $line) || preg_match('/^ {0,3}#{1,6}(?:\s|$)/', $line);

            if ($starts && $current !== null) {
                $blocks[] = $current;
                $current = null;
            }

            if (trim($line) !== '') {
                $current = $current === null ? [$offset, $line] : [$current[0], $current[1]."\n".$line];
            }

            if (preg_match('/^ {0,3}#{1,6}(?:\s|$)/', $line) && $current !== null) {
                $blocks[] = $current;
                $current = null;
            }

            $offset += strlen($line) + 1;
        }

        if ($current !== null) {
            $blocks[] = $current;
        }

        return $blocks;
    }

    protected static function links(string $code, string $visible): array
    {
        $issues = [];
        $offset = 0;

        foreach (explode("\n", $code) as $line) {
            if (str_contains($visible, '](') && preg_match_all(self::LINK_OPEN, $line, $found, PREG_OFFSET_CAPTURE)) {
                foreach ($found[0] as [$match, $at]) {
                    $end = $at + strlen($match);

                    if (str_contains(substr($line, $end), ')')) {
                        continue;
                    }

                    $issues[] = [
                        'kind' => 'link',
                        'marker' => ')',
                        'text' => $match,
                        'start' => $offset + $at,
                        'end' => $offset + $end,
                        'fix' => ['start' => $offset + $end, 'end' => $offset + $end, 'text' => ')'],
                    ];
                }
            }

            if (str_contains($visible, '] (') && preg_match_all(self::LINK_SPACE, $line, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                foreach ($found as $match) {
                    $space = $offset + $match[1][1];
                    $text = substr($match[0][0], 0, $match[1][1] - $match[0][1] + 2);

                    $issues[] = [
                        'kind' => 'link_space',
                        'marker' => null,
                        'text' => $text,
                        'start' => $offset + $match[0][1],
                        'end' => $offset + $match[0][1] + strlen($text),
                        'fix' => ['start' => $space, 'end' => $space + 1, 'text' => ''],
                    ];
                }
            }

            $offset += strlen($line) + 1;
        }

        return $issues;
    }

    protected static function lines(string $code): array
    {
        $lines = explode("\n", $code);
        $items = array_map(fn (string $line) => preg_match(self::LIST_ITEM, $line) === 1, $lines);
        $broken = array_map(fn (string $line) => preg_match(self::BROKEN_ITEM, $line) === 1, $lines);
        $issues = [];
        $offset = 0;

        foreach ($lines as $i => $line) {
            $near = ($items[$i - 1] ?? false) || ($items[$i + 1] ?? false) || ($broken[$i - 1] ?? false) || ($broken[$i + 1] ?? false);

            if ($broken[$i] && $near && preg_match(self::BROKEN_ITEM, $line, $match)) {
                $issues[] = self::insertSpace($line, $offset, strlen($match[1]), $match[2], 'list');
            } elseif (preg_match(self::HEADING, $line, $match)) {
                $issues[] = self::insertSpace($line, $offset, strlen($match[1]), $match[2], 'heading');
            }

            $offset += strlen($line) + 1;
        }

        return $issues;
    }

    protected static function insertSpace(string $line, int $offset, int $indent, string $marker, string $kind): array
    {
        preg_match('/^\S{0,24}/u', substr($line, $indent + strlen($marker)), $word);
        $text = $marker.($word[0] ?? '');
        $at = $offset + $indent + strlen($marker);

        return [
            'kind' => $kind,
            'marker' => $marker,
            'text' => $text,
            'start' => $offset + $indent,
            'end' => $offset + $indent + strlen($text),
            'fix' => ['start' => $at, 'end' => $at, 'text' => ' '],
        ];
    }

    protected static function images(string $code): array
    {
        if (! preg_match_all(self::IMAGE, $code, $found, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        return array_map(fn (array $match) => [
            'kind' => 'image',
            'marker' => null,
            'text' => $match[0],
            'start' => $match[1],
            'end' => $match[1] + strlen($match[0]),
            'fix' => null,
        ], $found[0]);
    }

    protected static function chars(string $text, array $issue): array
    {
        $at = fn (int $byte) => mb_strlen(substr($text, 0, $byte), 'UTF-8');

        $issue['start'] = $at($issue['start']);
        $issue['end'] = $at($issue['end']);

        if (isset($issue['fix'])) {
            $issue['fix']['start'] = $at($issue['fix']['start']);
            $issue['fix']['end'] = $at($issue['fix']['end']);
        }

        return $issue;
    }
}
