<?php

namespace App\Console\Commands\FixBugs;

use App\Console\Commands\Concerns\ChecksRemoteUrls;
use App\Models\Media;
use App\Services\MediaService;
use App\Services\StatusService;
use Illuminate\Console\Command;
use Throwable;

class FetchMissingMediaMimeType extends Command
{
    use ChecksRemoteUrls;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:fetch-missing-media-mime-type';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        foreach (Media::whereNotNull(['remote_url', 'status_id'])->whereNull('mime')->lazyByIdDesc(50, 'id') as $media) {
            try {
                $res = $this->headRemote($media->remote_url, 2);
            } catch (Throwable) {
                continue;
            }

            if (! $res->successful()) {
                continue;
            }

            if (! in_array($res->header('content-type'), explode(',', config_cache('pixelfed.media_types')))) {
                continue;
            }

            $media->mime = $res->header('content-type');

            if ($res->hasHeader('content-length')) {
                $media->size = $res->header('content-length');
            }

            $media->save();

            MediaService::del($media->status_id);
            StatusService::del($media->status_id);
            $this->info('mid:'.$media->id.' ('.$res->header('content-type').':'.$res->header('content-length').' bytes)');
        }
    }
}
