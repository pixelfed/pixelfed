<?php

namespace App\Console\Commands\Admin;

use App\Jobs\MediaPipeline\ProcessImage;
use App\Models\Media;
use App\Services\Media\ImageProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RegenerateThumbnails extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'regenerate:thumbnails';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Regenerate thumbnails';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        DB::transaction(function (): void {
            Media::whereIn('mime', ['image/jpeg', 'image/png', 'image/jpg'])
                ->chunk(50, function ($medias): void {
                    foreach ($medias as $media) {
                        ProcessImage::dispatch($media, ImageProcessor::MODE_THUMBNAIL);
                    }
                });
        });
    }
}
