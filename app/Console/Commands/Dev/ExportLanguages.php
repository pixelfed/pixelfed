<?php

namespace App\Console\Commands\Dev;

use App\Util\Localization\FrontendMessages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ExportLanguages extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'i18n:export {--force : Bypass the local environment check}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Build the available locales manifest (lang/locales.json) and the web app message files.';

    /**
     * Display-name overrides for locale codes that ICU cannot resolve
     * correctly. Crowdin uses some non-standard codes (e.g. custom
     * languages) that would otherwise render as the wrong language or as
     * the raw code via locale_get_display_name().
     *
     * @var array<string, array{name: string, nativeName: string}>
     */
    protected const LOCALE_OVERRIDES = [
        // Crowdin custom "Pirate English". Uses the BCP-47 private-use form
        // en-x-pirate (the old en-PT code collided with English (Portugal)).
        'en-x-pirate' => ['name' => 'Pirate (English)', 'nativeName' => 'Pirate (English)'],

        // Klingon. 'tlh' is valid BCP-47 (ICU renders "Klingon"), but ICU has
        // no native-name form, so pin both for a consistent label. Mapped from
        // Crowdin's tlh-AA (AA is a fake region) via crowdin.yml.
        'tlh' => ['name' => 'Klingon', 'nativeName' => 'tlhIngan Hol'],
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (config('app.env') !== 'local' && ! $this->option('force')) {
            $this->error('This command is meant for development purposes and should only be run in a local environment');
            $this->line('Use --force to run it anyway.');

            return Command::FAILURE;
        }

        $langs = [];

        foreach (new \DirectoryIterator(lang_path()) as $io) {
            $name = $io->getFilename();
            if ($io->isDot() || $name === 'vendor') {
                continue;
            }

            if ($io->isDir()) {
                $langs[] = $name;
            }
        }

        $this->writeLocalesManifest($langs);

        $this->info('Wrote '.count($langs).' locales to lang/locales.json');

        $this->writeFrontendMessages($langs);

        return Command::SUCCESS;
    }

    protected function writeFrontendMessages(array $langs): void
    {
        $dir = resource_path(FrontendMessages::OUTPUT);
        File::ensureDirectoryExists($dir);

        foreach (File::glob($dir.'/*.json') as $file) {
            if (! in_array(pathinfo($file, PATHINFO_FILENAME), $langs, true)) {
                File::delete($file);
            }
        }

        $warnings = [];

        foreach ($langs as $locale) {
            File::put(FrontendMessages::path($locale), FrontendMessages::encode(FrontendMessages::forLocale($locale, $warnings)));
        }

        foreach ($warnings as $key) {
            $this->warn('Skipped '.$key.': its plural form cannot be converted for the web app.');
        }

        $this->info('Wrote '.count($langs).' web app message files to resources/'.FrontendMessages::OUTPUT);
    }

    /**
     * Write a static locales manifest (lang/locales.json) that is the single
     * source of truth for the available UI languages, avoiding a runtime
     * cache that can go stale (see Localization::languages()).
     *
     * Sorted by English display name so consumers render an alphabetical list.
     *
     * @param  array<int, string>  $langs  Valid locale codes (lang/ folders).
     */
    protected function writeLocalesManifest(array $langs): void
    {
        $locales = array_map(function ($code) {
            if (isset(self::LOCALE_OVERRIDES[$code])) {
                return array_merge(['code' => $code], self::LOCALE_OVERRIDES[$code]);
            }

            return [
                'code' => $code,
                'name' => locale_get_display_name($code, 'en'),
                'nativeName' => locale_get_display_name($code, $code),
            ];
        }, $langs);

        usort($locales, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });

        $json = json_encode($locales, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        file_put_contents(lang_path('locales.json'), $json);
    }
}
