<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\GroupImageCopy;
use App\Services\Groups\GroupImageCopyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class GroupImageClearPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    const CHUNK = 200;

    public $timeout = 280;

    public $tries = 1;

    public function handle(): void
    {
        $copies = GroupImageCopy::query()->orderBy('id')->limit(self::CHUNK)->get();

        foreach ($copies as $copy) {
            GroupImageCopyService::forget($copy);
        }

        if ($copies->count() === self::CHUNK) {
            self::dispatch()->onQueue('groups');

            return;
        }

        GroupImageCopyService::setState(null);
    }
}
