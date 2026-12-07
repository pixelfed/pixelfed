<?php

namespace App\Console\Commands\Admin;

use App\Models\CustomEmoji;
use App\Services\CustomEmojiStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ImportEmojis extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:emojis
                            {path : Path to a tar.gz archive with the emojis}
                            {--prefix : Define a prefix for the emjoi shortcode}
                            {--suffix : Define a suffix for the emjoi shortcode}
                            {--overwrite : Overwrite existing emojis}
                            {--disabled : Import all emojis as disabled}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import emojis to the database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = $this->argument('path');

        if (! file_exists($path) || ! mime_content_type($path) == 'application/x-tar') {
            $this->error('Path does not exist or is not a tarfile');

            return Command::FAILURE;
        }

        $imported = 0;
        $skipped = 0;
        $failed = 0;

        $tar = new \PharData($path);
        $tar->decompress();

        foreach (new \RecursiveIteratorIterator($tar) as $entry) {
            $this->line("Processing {$entry->getFilename()}");
            if (! $entry->isFile() || ! $this->isImage($entry) || ! $this->isEmoji($entry->getPathname())) {
                $failed++;

                continue;
            }

            $filename = pathinfo($entry->getFilename(), PATHINFO_FILENAME);

            // Skip macOS shadow files
            if (str_starts_with($filename, '._')) {
                continue;
            }

            $shortcode = implode('', [
                $this->option('prefix'),
                $filename,
                $this->option('suffix'),
            ]);

            $customEmoji = CustomEmoji::whereShortcode($shortcode)->first();

            if ($customEmoji && ! $this->option('overwrite')) {
                $skipped++;

                continue;
            }

            $shrink = CustomEmojiStorageService::shrinkUploads();
            $file = CustomEmojiStorageService::prepare((string) file_get_contents($entry->getPathname()), $shrink, null, $shrink && CustomEmojiStorageService::webpLocal());

            if (! is_array($file)) {
                $failed++;

                continue;
            }

            $emoji = $customEmoji ?? new CustomEmoji;
            $emoji->shortcode = $shortcode;
            $emoji->domain = config('pixelfed.domain.app');
            $emoji->disabled = $this->option('disabled');
            $emoji->save();

            if (! CustomEmojiStorageService::store($emoji, $file)) {
                if (! $customEmoji) {
                    $emoji->delete();
                }
                $failed++;

                continue;
            }

            $imported++;
            Cache::forget('pf:custom_emoji');
        }

        $this->line("Imported: {$imported}");
        $this->line("Skipped: {$skipped}");
        $this->line("Failed: {$failed}");

        // delete file
        unlink(str_replace('.tar.gz', '.tar', $path));

        return Command::SUCCESS;
    }

    private function isImage($file): bool
    {
        $image = getimagesize($file->getPathname());

        return $image !== false;
    }

    private function isEmoji($filename): bool
    {
        $allowedMimeTypes = ['image/png', 'image/jpeg', 'image/webp', 'image/jpg'];
        $mimeType = mime_content_type($filename);

        return in_array($mimeType, $allowedMimeTypes);
    }
}
