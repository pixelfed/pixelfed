<?php

namespace App\Util\ActivityPub\Inbox;

use App\Jobs\StoryPipeline\StoryFetch;
use App\Jobs\StoryPipeline\StoryPollResultsDeliver;
use App\Models\Status;
use App\Models\Story;
use App\Services\DirectMessageService;
use App\Services\FollowerService;
use App\Services\SanitizeService;
use App\Services\StoryIndexService;
use App\Services\StoryPollService;
use App\Services\StoryService;
use App\Services\StoryViewService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait HandlesStories
{
    public function handleAddActivity(): void
    {
        if (! $this->payloadHasKeys(['actor', 'object'])) {
            return;
        }

        if (isset($this->payload['target'])) {
            $this->handleCollectionAdd();

            return;
        }

        $actor = $this->payload['actor'];
        $obj = $this->payload['object'];

        if (! Helpers::validateUrl($actor)) {
            return;
        }

        if (! isset($obj['type'])) {
            return;
        }

        if ($obj['type'] === 'Story' && (bool) config_cache('instance.stories.enabled') && StoryService::federationEnabled()) {
            StoryFetch::dispatch($this->payload);
        }
    }

    public function handleViewActivity(): void
    {
        if (! $this->payloadHasKeys(['actor', 'object'])) {
            return;
        }

        $actor = $this->payload['actor'];
        $obj = $this->payload['object'];

        if (! Helpers::validateUrl($actor)) {
            return;
        }

        if (! $obj || ! is_array($obj)) {
            return;
        }

        if (! isset($obj['type']) || ! isset($obj['object']) || $obj['type'] != 'Story') {
            return;
        }

        if (! Helpers::validateLocalUrl($obj['object'])) {
            return;
        }

        $profile = Helpers::profileFetch($actor);
        $storyId = Str::afterLast($obj['object'], '/');

        $story = Story::whereActive(true)
            ->whereLocal(true)
            ->find($storyId);

        if (! $story) {
            return;
        }

        if ($this->isDomainBlocked($story->profile_id, $profile->domain)) {
            return;
        }

        if (! FollowerService::follows($profile->id, $story->profile_id)) {
            return;
        }

        app(StoryViewService::class)->record($story, (int) $profile->id);
    }

    /**
     * A remote follower voting on a local story's poll. Records the vote
     * (votes are final) and sends the current counts back to their server.
     */
    public function handleStoryVoteActivity(): void
    {
        if (! $this->payloadHasKeys(['actor', 'id', 'object'])) {
            return;
        }

        $actor = $this->payload['actor'];
        $obj = $this->payload['object'];

        if (! is_string($actor) || ! is_string($this->payload['id']) || ! Helpers::validateUrl($actor) || ! $this->hostsMatch($this->payload['id'], $actor)) {
            return;
        }

        if (! is_array($obj) || ($obj['type'] ?? null) !== 'Story' || ! is_string($obj['object'] ?? null)) {
            return;
        }

        if (! Helpers::validateLocalUrl($obj['object'])) {
            return;
        }

        $story = Story::whereActive(true)
            ->whereLocal(true)
            ->find(Str::afterLast($obj['object'], '/'));

        if (! $story || ($story->expires_at && $story->expires_at->isPast())) {
            return;
        }

        $poll = StoryPollService::stored($story->story);
        if (! $poll) {
            return;
        }

        $choice = isset($obj['choice']) && is_numeric($obj['choice']) ? (int) $obj['choice'] : null;
        if ($choice === null && is_string($obj['name'] ?? null)) {
            $found = array_search($obj['name'], $poll['options'], true);
            $choice = $found === false ? null : (int) $found;
        }
        if ($choice === null || ! isset($poll['options'][$choice])) {
            return;
        }

        $profile = Helpers::profileFetch($actor);
        if (! $profile || ! $profile->domain || (int) $profile->id === (int) $story->profile_id) {
            return;
        }

        if ($this->isDomainBlocked($story->profile_id, $profile->domain)) {
            return;
        }

        if (! FollowerService::follows($profile->id, $story->profile_id)) {
            return;
        }

        StoryPollService::vote((int) $story->id, (int) $profile->id, $choice);
        StoryPollResultsDeliver::dispatch($story, $profile)->onQueue('story');
    }

    /**
     * A remote author's server sending the current counts for a poll on one
     * of its stories, after someone here voted.
     */
    public function handleStoryPollResultsActivity(): void
    {
        if (! $this->payloadHasKeys(['actor', 'object'])) {
            return;
        }

        $actor = $this->payload['actor'];
        $obj = $this->payload['object'];

        if (! is_string($actor) || ! Helpers::validateUrl($actor)) {
            return;
        }

        if (! is_array($obj) || ($obj['type'] ?? null) !== 'Story' || ! is_string($obj['object'] ?? null) || ! is_array($obj['counts'] ?? null)) {
            return;
        }

        if (! $this->hostsMatch($obj['object'], $actor)) {
            return;
        }

        $story = Story::whereObjectId($obj['object'])->whereLocal(false)->whereActive(true)->first();
        if (! $story) {
            return;
        }

        $profile = Helpers::profileFetch($actor);
        if (! $profile || (int) $profile->id !== (int) $story->profile_id) {
            return;
        }

        foreach ($obj['counts'] as $count) {
            if (! is_numeric($count)) {
                return;
            }
        }

        if (StoryPollService::applyRemoteCounts($story, $obj['counts'])) {
            app(StoryIndexService::class)->indexStory($story);
        }
    }

    public function handleStoryReactionActivity(): void
    {
        $this->handleStoryInteraction('story:reaction', 'story:react');
    }

    public function handleStoryReplyActivity(): void
    {
        $this->handleStoryInteraction('story:reply', 'story:comment');
    }

    /**
     * Shared handler for story reactions and replies.
     *
     * @param  string  $statusType  The status type (story:reaction or story:reply)
     * @param  string  $dmType  The DM type (story:react or story:comment)
     */
    protected function handleStoryInteraction(string $statusType, string $dmType): void
    {
        if (! $this->payloadHasKeys(['actor', 'id', 'inReplyTo', 'content'])) {
            return;
        }

        $id = $this->payload['id'];
        $actor = $this->payload['actor'];
        $storyUrl = $this->payload['inReplyTo'];
        $to = $this->payload['to'];
        $text = app(SanitizeService::class)->html($this->payload['content']);

        if (! $this->hostsMatch($id, $actor)) {
            return;
        }

        if (! Helpers::validateUrl($id) || ! Helpers::validateUrl($actor)) {
            return;
        }

        if (! Helpers::validateLocalUrl($storyUrl)) {
            return;
        }

        if (! Helpers::validateLocalUrl($to)) {
            return;
        }

        // Dedup against the canonical (suffix-stripped) form that is actually
        // stored, so a redelivered activity is recognized instead of racing the
        // unique index on statuses.object_url / statuses.uri.
        $url = $this->stripActivitySuffix($id);

        if (Status::whereObjectUrl($url)->exists()) {
            return;
        }

        $storyId = Str::afterLast($storyUrl, '/');
        $targetProfile = Helpers::profileFetch($to);

        $story = Story::whereProfileId($targetProfile->id)->find($storyId);

        if (! $story) {
            return;
        }

        if ($statusType === 'story:reply') {
            if ($story->can_reply == false || ! StoryService::repliesEnabled()) {
                return;
            }
        } elseif ($story->can_react == false) {
            return;
        }

        $actorProfile = Helpers::profileFetch($actor);

        if ($this->isDomainBlocked($targetProfile->id, $actorProfile->domain)) {
            return;
        }

        if (! FollowerService::follows($actorProfile->id, $targetProfile->id)) {
            return;
        }

        $entitiesKey = $statusType === 'story:reaction' ? 'reaction' : 'caption';
        $metaKey = $statusType === 'story:reaction' ? 'reaction' : 'caption';

        $status = new Status;
        $status->profile_id = $actorProfile->id;
        $status->type = $statusType;
        $status->url = $url;
        $status->uri = $url;
        $status->object_url = $url;
        $status->caption = $text;
        $status->rendered = '';
        $status->scope = 'direct';
        $status->visibility = 'direct';
        $status->in_reply_to_profile_id = $story->profile_id;
        $status->entities = json_encode([
            'story_id' => $story->id,
            $entitiesKey => $text,
        ]);
        $status->save();

        app(DirectMessageService::class)->storeStoryMessage(
            $actorProfile,
            $targetProfile,
            $dmType,
            $text,
            [
                'story_username' => $targetProfile->username,
                'story_actor_username' => $actorProfile->username,
                'story_id' => $story->id,
                'story_profile_id' => (string) $story->profile_id,
                'story_media_url' => url(Storage::url($story->path)),
                'story_type' => $story->type,
                'story_expires_at' => $story->expires_at?->toAtomString(),
                $metaKey => $text,
            ],
            $status->id,
            $url
        );
    }
}
