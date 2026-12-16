<?php

namespace App\Jobs\StoryPipeline;

use App\Models\Profile;
use App\Models\Story;
use App\Services\ActivityPubFanoutService;
use App\Services\Federation\FederationPolicy;
use App\Services\FollowerService;
use App\Services\FractalService;
use App\Services\StoryService;
use App\Transformer\ActivityPub\Verb\CreateStory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class StoryFanout implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $story;

    /**
     * Delete the job if its models no longer exist.
     *
     * @var bool
     */
    public $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(Story $story)
    {
        $this->story = $story;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $story = $this->story;
        $profile = $story->profile;

        if ($story->local == false || $story->remote_url || $story->local_only) {
            return;
        }

        StoryService::delLatest($story->profile_id);

        $audience = FollowerService::softwareAudience($story->profile_id, 'pixelfed');
        $post = is_array($story->story) && is_array($story->story['post'] ?? null) ? $story->story['post'] : null;
        $author = $post && isset($post['profile_id']) ? Profile::query()->find($post['profile_id']) : null;

        if ($author && $author->domain !== null && ($author->sharedInbox ?: $author->inbox_url) && FederationPolicy::allows($author->domain)) {
            $audience = array_values(array_unique([...(array) $audience, $author->sharedInbox ?: $author->inbox_url]));
        }

        if (empty($audience)) {
            return;
        }

        $activity = FractalService::item($story, new CreateStory);

        ActivityPubFanoutService::dispatch($profile, $activity, $audience);
    }
}
