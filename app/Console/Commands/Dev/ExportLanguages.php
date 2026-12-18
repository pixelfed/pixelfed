<?php

namespace App\Console\Commands\Dev;

use Illuminate\Console\Command;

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
    protected $description = 'Build the available locales manifest (lang/locales.json).';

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

        return Command::SUCCESS;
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
