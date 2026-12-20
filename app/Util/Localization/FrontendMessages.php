<?php

namespace App\Util\Localization;

use Illuminate\Support\Facades\File;

class FrontendMessages
{
    /**
     * Translation groups the web app reads. Everything else stays on the
     * server, so the web app bundle only carries strings it can show.
     */
    public const WEB_APP = ['helpcenter', 'web', 'webui'];

    public const OUTPUT = 'js/i18n/locales';

    public static function groups(string $locale): array
    {
        $groups = [];

        foreach (File::glob(lang_path($locale.'/*.php')) as $file) {
            $group = pathinfo($file, PATHINFO_FILENAME);

            if (in_array($group, self::WEB_APP, true)) {
                $groups[] = $group;
            }
        }

        sort($groups);

        return $groups;
    }

    public static function forLocale(string $locale, array &$warnings = []): array
    {
        $loader = app('translation.loader');
        $messages = [];

        foreach (self::groups($locale) as $group) {
            $lines = $loader->load($locale, $group, '*');

            if (! is_array($lines) || $lines === []) {
                continue;
            }

            $converted = self::convertTree($lines, $group, $warnings, $locale);

            if ($converted !== []) {
                $messages[$group] = $converted;
            }
        }

        return $messages;
    }

    public static function convertTree(array $lines, string $path, array &$warnings, string $locale = ''): array
    {
        $out = [];

        foreach ($lines as $key => $value) {
            $here = $path.'.'.$key;

            if (is_array($value)) {
                $child = self::convertTree($value, $here, $warnings, $locale);

                if ($child !== []) {
                    $out[$key] = $child;
                }

                continue;
            }

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $message = self::convert($value);

            if ($message === null) {
                $warnings[] = trim($locale.' '.$here);

                continue;
            }

            $out[$key] = $message;
        }

        return $out;
    }

    public static function convert(string $line): ?string
    {
        if (! str_contains($line, '|')) {
            return self::escape($line);
        }

        $forms = self::pluralForms($line);

        if ($forms === null) {
            return null;
        }

        return implode(' | ', array_map(fn (string $form) => self::escape($form), $forms));
    }

    public static function pluralForms(string $line): ?array
    {
        $segments = explode('|', $line);
        $forms = [];

        foreach ($segments as $index => $segment) {
            $segment = trim($segment);

            if (preg_match('/^[\{\[]([^\[\]\{\}]*)[\}\]]\s*(.*)$/s', $segment, $match)) {
                $range = preg_replace('/\s+/', '', $match[1]);
                $allowed = match ($index) {
                    0 => ['0'],
                    1 => ['1'],
                    default => ['2,*'],
                };

                if (! in_array($range, $allowed, true) || ($index > 0 && count($segments) !== 3)) {
                    return null;
                }

                $segment = trim($match[2]);
            }

            if ($segment === '') {
                return null;
            }

            $forms[] = $segment;
        }

        return count($forms) > 1 ? $forms : null;
    }

    public static function escape(string $text): string
    {
        $text = preg_replace('/(?<![\w:\/]):([A-Za-z_][A-Za-z0-9_]*)/', '{$1}', $text);

        return preg_replace_callback(
            '/\{[A-Za-z_][A-Za-z0-9_]*\}|[{}@|]/',
            fn (array $match) => strlen($match[0]) > 1 ? $match[0] : "{'".$match[0]."'}",
            $text,
        );
    }

    public static function encode(array $messages): string
    {
        $json = json_encode(
            $messages === [] ? new \stdClass : $messages,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        return preg_replace_callback('/^( +)/m', fn (array $match) => str_repeat(' ', intdiv(strlen($match[1]), 2)), $json)."\n";
    }

    public static function path(string $locale): string
    {
        return resource_path(self::OUTPUT.'/'.$locale.'.json');
    }
}
