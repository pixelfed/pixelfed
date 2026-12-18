<?php

use Illuminate\Support\Facades\Artisan;

function manifestEntries(): array
{
    return json_decode(file_get_contents(lang_path('locales.json')), true, 512, JSON_THROW_ON_ERROR);
}

function manifestCodes(): array
{
    return array_column(manifestEntries(), 'code');
}

function langFolders(): array
{
    $folders = [];
    foreach (new DirectoryIterator(lang_path()) as $io) {
        if ($io->isDir() && ! $io->isDot() && $io->getFilename() !== 'vendor') {
            $folders[] = $io->getFilename();
        }
    }
    sort($folders);

    return $folders;
}

function langPhpFiles(string $code): array
{
    return array_map('basename', glob(lang_path($code).'/*.php') ?: []);
}

function translatedStrings(string $file): array
{
    $strings = [];
    $data = require $file;
    array_walk_recursive($data, function ($value) use (&$strings) {
        if (is_string($value) && trim($value) !== '') {
            $strings[] = $value;
        }
    });

    return $strings;
}

function visibleText(string $value): string
{
    $value = preg_replace('/:[A-Za-z_][A-Za-z0-9_]*/', '', $value);
    $value = preg_replace('#https?://\S+#', '', $value);

    return strip_tags($value);
}

describe('script consistency', function () {
    it('keeps each script-tagged locale in its own script', function () {
        $patterns = [
            'Cyrl' => '/\p{Latin}/u',
            'Latn' => '/\p{Cyrillic}/u',
            'Arab' => '/\p{Latin}/u',
            'Hans' => '/\p{Latin}/u',
            'Hant' => '/\p{Latin}/u',
        ];
        $offenders = [];
        $checked = 0;
        foreach (manifestCodes() as $code) {
            if (! preg_match('/^[a-z]{2,3}-([A-Z][a-z]{3})/', $code, $m) || ! isset($patterns[$m[1]])) {
                continue;
            }
            foreach (glob(lang_path($code).'/*.php') as $file) {
                $checked++;
                foreach (translatedStrings($file) as $string) {
                    if (preg_match($patterns[$m[1]], visibleText($string))) {
                        $offenders[] = $code.'/'.basename($file).': '.$string;
                    }
                }
            }
        }
        expect($checked)->toBeGreaterThan(0);
        expect($offenders)->toBe([]);
    });
});

describe('manifest and folders', function () {
    it('has a folder for every manifest code', function () {
        $missing = array_diff(manifestCodes(), langFolders());
        expect(array_values($missing))->toBe([]);
    });

    it('lists every lang folder in the manifest', function () {
        $unlisted = array_diff(langFolders(), manifestCodes());
        expect(array_values($unlisted))->toBe([]);
    });
});

describe('file parity with en-US', function () {
    it('has no php files that are absent from en-US', function () {
        $source = langPhpFiles('en-US');
        $extra = [];
        foreach (langFolders() as $code) {
            foreach (array_diff(langPhpFiles($code), $source) as $file) {
                $extra[] = $code.'/'.$file;
            }
        }
        expect($extra)->toBe([]);
    });

    it('does not miss more en-US files than the current baseline', function () {
        $source = langPhpFiles('en-US');
        $missing = 0;
        foreach (langFolders() as $code) {
            $missing += count(array_diff($source, langPhpFiles($code)));
        }
        expect($missing)->toBeLessThanOrEqual(93);
    });
});

describe('frontend.json parity', function () {
    function frontendKeys(string $code): array
    {
        $data = json_decode(file_get_contents(lang_path($code.'/frontend.json')), true, 512, JSON_THROW_ON_ERROR);
        $keys = array_keys($data);
        sort($keys);

        return $keys;
    }

    it('exists for every manifest code and nowhere else', function () {
        $withFile = array_values(array_filter(langFolders(), fn ($code) => is_file(lang_path($code.'/frontend.json'))));
        $codes = manifestCodes();
        sort($codes);
        expect($withFile)->toBe($codes);
    });

    it('has exactly the en-US keys in every locale', function () {
        $source = frontendKeys('en-US');
        $drift = [];
        foreach (manifestCodes() as $code) {
            $actual = frontendKeys($code);
            foreach (array_diff($source, $actual) as $key) {
                $drift[] = $code.' missing '.$key;
            }
            foreach (array_diff($actual, $source) as $key) {
                $drift[] = $code.' extra '.$key;
            }
        }
        expect($drift)->toBe([]);
    });
});

describe('manifest shape', function () {
    it('has complete, unique and sorted entries', function () {
        $entries = manifestEntries();
        foreach ($entries as $entry) {
            expect(array_keys($entry))->toBe(['code', 'name', 'nativeName']);
            foreach ($entry as $value) {
                expect(is_string($value) && $value !== '')->toBeTrue();
            }
        }
        $codes = array_column($entries, 'code');
        expect(array_unique($codes))->toHaveCount(count($codes));
        $names = array_column($entries, 'name');
        $sorted = $names;
        usort($sorted, 'strcasecmp');
        expect($names)->toBe($sorted);
    });

    it('matches the output of i18n:export', function () {
        $path = lang_path('locales.json');
        $committed = file_get_contents($path);
        try {
            expect(Artisan::call('i18n:export', ['--force' => true]))->toBe(0);
            $generated = file_get_contents($path);
        } finally {
            file_put_contents($path, $committed);
        }
        expect($committed)->toBe($generated);
    });
});

describe('crowdin.yml', function () {
    it('maps to known locales with identical blocks in every file entry', function () {
        $yaml = file_get_contents(base_path('crowdin.yml'));
        preg_match('/languages_mapping: &locale_mapping\n\s+locale:\n((?:\s{8}\S.*\n)+)/', $yaml, $block);
        expect($block)->not->toBe([]);
        preg_match_all("/^\s+'?([\w-]+)'?: ([\w-]+)$/m", $block[1], $pairs, PREG_SET_ORDER);
        expect($pairs)->not->toBe([]);
        $codes = manifestCodes();
        foreach ($pairs as [, , $target]) {
            expect($codes)->toContain($target);
        }

        $active = preg_replace('/^\s*#.*$/m', '', $yaml);
        $entries = preg_match_all('/^\s+- source:/m', $active);
        $inherited = preg_match_all('/languages_mapping: \*locale_mapping$/m', $active);
        expect($entries)->toBeGreaterThan(1);
        expect($inherited)->toBe($entries - 1);
        expect(preg_match_all('/languages_mapping:/', $active))->toBe($entries);
    });
});
