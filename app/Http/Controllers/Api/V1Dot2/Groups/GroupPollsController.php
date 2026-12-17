<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Jobs\GroupsPipeline\GroupPollTallyPipeline;
use App\Jobs\GroupsPipeline\GroupPollVotePipeline;
use App\Models\GroupPoll;
use App\Models\GroupPollVote;
use App\Models\GroupPost;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupPollService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupPollsController extends GroupsApiController
{
    public function vote(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->interactable($id, $user);
        $pid = (int) $user->profile_id;

        abort_unless(GroupService::canLike($group->id, $pid), 403, 'You cannot vote in this group right now.');

        $post = $this->findPost($group, $postId);
        $poll = $this->poll($post);

        $this->validate($request, [
            'choices' => 'required|array|min:1|max:'.GroupPollService::MAX_REMOTE_OPTIONS,
            'choices.*' => 'required|integer|min:0',
        ]);

        $choices = array_map('intval', (array) $request->input('choices'));
        $error = GroupPollService::vote($poll, $pid, $choices);

        abort_if($error !== null, 422, (string) $error);

        $poll->refresh();

        if ($poll->remote) {
            GroupPollVotePipeline::dispatch((int) $poll->id, $pid, $choices);
        } else {
            GroupPollTallyPipeline::queueFor($post);
        }

        GroupService::log($group->id, $pid, 'group:poll:voted', ['status_id' => $post->id], GroupPost::class, $post->id);

        return response()->json(GroupPollService::present($poll, $pid, $this->own($poll, $pid)));
    }

    public function voters(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->readable($id, $user);
        $post = $this->findPost($group, $postId);
        $poll = $this->poll($post);
        $pid = (int) $user->profile_id;

        abort_unless(GroupPollService::canSeeVoters($poll, $pid), 403, 'Votes in this poll are private.');

        $this->validate($request, [
            'choice' => 'required|integer|min:0|max:'.(count($poll->options ?? []) - 1),
            'cursor' => 'sometimes|nullable|string|max:20',
        ]);

        $page = GroupPollService::voters($poll, $request->integer('choice'), $request->input('cursor'));

        return response()->json([
            'data' => $page['data'],
            'meta' => [
                'next_cursor' => $page['next_cursor'],
                'hidden' => $page['hidden'],
            ],
        ]);
    }

    public function end(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->findGroup($id);
        $post = $this->findPost($group, $postId);
        $poll = $this->poll($post);
        $pid = (int) $user->profile_id;

        abort_unless((int) $post->profile_id === $pid || $this->canModerate($group, $user), 403, 'Only the author or a moderator can end this poll.');
        abort_if($poll->remote, 422, 'This poll is run by another server.');

        if (! $poll->ended()) {
            GroupPollService::end($poll);
            GroupFederationService::postUpdated($group, $post);
            GroupService::log($group->id, $pid, 'group:poll:ended', ['status_id' => $post->id], GroupPost::class, $post->id);
        }

        return response()->json(GroupPollService::present($poll->refresh(), $pid, $this->own($poll, $pid)));
    }

    protected function poll(GroupPost $post): GroupPoll
    {
        $poll = GroupPollService::forPost($post->id);

        abort_unless($poll, 404, 'This post has no poll.');

        return $poll;
    }

    /**
     * @return array<int, int>
     */
    protected function own(GroupPoll $poll, int $pid): array
    {
        return GroupPollVote::query()
            ->where('group_poll_id', $poll->id)
            ->where('profile_id', $pid)
            ->orderBy('choice')
            ->pluck('choice')
            ->map(fn ($choice) => (int) $choice)
            ->all();
    }
}
