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
use Illuminate\Support\Str;

/**
 * Sends a local poll's current counts to the server of a remote account
 * that just voted, as a Story:PollResults activity from the author.
 */
class StoryPollResultsDeliver implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $story;

    protected $voter;

    /**
     * Delete the job if its models no longer exist.
     *
     * @var bool
     */
    public $deleteWhenMissingModels = true;

    public function __construct(Story $story, Profile $voter)
    {
        $this->story = $story;
        $this->voter = $voter;
    }

    public function handle(): void
    {
        $story = $this->story;
        $voter = $this->voter;
        if (! $story->local || ! $voter->domain) {
            return;
        }

        $poll = StoryPollService::stored($story->story);
        $author = $story->profile;
        $to = $voter->sharedInbox ?: $voter->inbox_url;
        if (! $poll || ! $author || ! $to) {
            return;
        }

        $counts = StoryPollService::counts((int) $story->id, count($poll['options']));

        $payload = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $author->permalink('#stories/'.$story->id.'/poll-results/'.Str::random(12)),
            'type' => 'Story:PollResults',
            'to' => $voter->permalink(),
            'actor' => $author->permalink(),
            'object' => [
                'type' => 'Story',
                'object' => $story->url(),
                'counts' => $counts,
                'votersCount' => array_sum($counts),
            ],
        ];

        Helpers::sendSignedObject($author, $to, $payload);
    }
}
