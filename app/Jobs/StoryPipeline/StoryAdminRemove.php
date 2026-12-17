<?php

namespace App\Jobs\StoryPipeline;

use App\Models\Story;
use App\Services\StoryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class StoryAdminRemove implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public function __construct(public int $storyId, public string $token) {}

    public function handle(): void
    {
        $key = StoryService::REMOVAL_KEY.$this->storyId;

        if (Cache::get($key) !== $this->token) {
            return;
        }

        $story = Story::find($this->storyId);

        if (! $story) {
            Cache::forget($key);

            return;
        }

        if ($story->local) {
            (new StoryDelete($story))->handle();
        } else {
            StoryService::removeRotateQueue($story->id);
            StoryService::delLatest($story->profile_id);

            if ($story->path && Storage::exists($story->path)) {
                Storage::delete($story->path);
            }

            $story->views()->delete();
            $story->delete();
        }

        Cache::forget($key);
    }
}
