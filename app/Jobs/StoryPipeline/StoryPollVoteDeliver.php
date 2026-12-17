<?php

namespace App\Jobs\StoryPipeline;

use App\Models\Profile;
use App\Models\Story;
use App\Services\StoryPollService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Sends a local account's vote on a remote story's poll to the author's
 * server as a Story:Vote activity.
 */
class StoryPollVoteDeliver implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $story;

    protected $profile;

    protected $choice;

    /**
     * Delete the job if its models no longer exist.
     *
     * @var bool
     */
    public $deleteWhenMissingModels = true;

    public function __construct(Story $story, Profile $profile, int $choice)
    {
        $this->story = $story;
        $this->profile = $profile;
        $this->choice = $choice;
    }

    public function handle(): void
    {
        $story = $this->story;
        if ($story->local || ! $story->object_id) {
            return;
        }

        $poll = StoryPollService::stored($story->story);
        if (! $poll || ! isset($poll['options'][$this->choice])) {
            return;
        }

        $actor = $this->profile;
        $target = $story->profile;
        if (! $target || ! $target->inbox_url) {
            return;
        }

        $payload = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $actor->permalink('#stories/'.$story->id.'/vote'),
            'type' => 'Story:Vote',
            'to' => $target->permalink(),
            'actor' => $actor->permalink(),
            'object' => [
                'type' => 'Story',
                'object' => $story->object_id,
                'choice' => $this->choice,
                'name' => $poll['options'][$this->choice],
            ],
        ];

        Helpers::sendSignedObject($actor, $target->inbox_url, $payload);
    }
}
