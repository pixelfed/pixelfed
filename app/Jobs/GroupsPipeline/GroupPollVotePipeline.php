<?php

namespace App\Jobs\GroupsPipeline;

use App\Federation\ActivityBuilders\GroupActivityBuilder;
use App\Models\GroupPoll;
use App\Models\GroupPollVote;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Util\ActivityPub\Helpers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GroupPollVotePipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $timeout = 60;

    /**
     * @param  array<int, int>  $choices
     */
    public function __construct(
        public int $pollId,
        public int $profileId,
        public array $choices,
    ) {
        $this->onQueue('groups');
    }

    public function handle(): void
    {
        $poll = GroupPoll::query()->find($this->pollId);
        $post = $poll ? GroupPost::query()->find($poll->group_post_id) : null;
        $voter = Profile::query()->whereNull('domain')->find($this->profileId);
        $author = $post ? Profile::query()->whereNotNull('domain')->find($post->profile_id) : null;

        if (! $poll || ! $poll->remote || ! $post || ! $post->remote_url || ! $voter || ! $author || ! $author->inbox_url) {
            return;
        }

        $context = [GroupActivityBuilder::CONTEXT[0], ['pixelfed' => 'http://pixelfed.org/ns#', 'voterVisibility' => 'pixelfed:voterVisibility']];
        $options = array_values($poll->options ?? []);

        foreach (array_unique(array_map('intval', $this->choices)) as $choice) {
            $vote = GroupPollVote::query()
                ->where('group_poll_id', $poll->id)
                ->where('profile_id', $voter->id)
                ->where('choice', $choice)
                ->first();

            if (! $vote || ! isset($options[$choice])) {
                continue;
            }

            $id = $voter->permalink('#group-poll-votes/'.$vote->id);

            Helpers::sendSignedObject($voter, $author->inbox_url, [
                '@context' => $context,
                'id' => $id.'/activity',
                'type' => 'Create',
                'actor' => $voter->permalink(),
                'to' => [$author->permalink()],
                'object' => [
                    'id' => $id,
                    'type' => 'Note',
                    'name' => $options[$choice],
                    'attributedTo' => $voter->permalink(),
                    'to' => [$author->permalink()],
                    'inReplyTo' => $post->remote_url,
                    'voterVisibility' => $poll->voters,
                ],
            ]);
        }
    }
}
