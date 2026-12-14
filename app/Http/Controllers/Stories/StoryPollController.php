<?php

namespace App\Http\Controllers\Stories;

use App\Http\Controllers\Controller;
use App\Jobs\StoryPipeline\StoryPollVoteDeliver;
use App\Models\Follower;
use App\Models\Story;
use App\Models\StoryPollVote;
use App\Services\AccountService;
use App\Services\StoryPollService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StoryPollController extends Controller
{
    public function vote(Request $request, $id): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $validated = $request->validate([
            'choice' => 'required|integer|min:0|max:'.(StoryPollService::MAX_OPTIONS - 1),
        ]);

        $pid = (int) $request->user()->profile_id;
        $story = Story::whereActive(true)->findOrFail($id);
        abort_if($story->expires_at && $story->expires_at->isPast(), 404);

        $poll = StoryPollService::stored($story->story);
        abort_if(! $poll, 404);
        abort_if((int) $story->profile_id === $pid, 422, 'You can\'t vote on your own poll.');

        $following = Follower::whereProfileId($pid)->whereFollowingId($story->profile_id)->exists();
        abort_if(! $following, 403, 'Invalid permission');

        $choice = (int) $validated['choice'];
        if ($choice >= count($poll['options'])) {
            throw ValidationException::withMessages([
                'choice' => 'Pick one of the poll\'s options.',
            ]);
        }

        $recorded = StoryPollService::vote((int) $story->id, $pid, $choice);
        if ($recorded && ! $story->local) {
            StoryPollVoteDeliver::dispatch($story, $request->user()->profile, $choice)->onQueue('story');
        }

        return response()->json(StoryPollService::forViewer($poll, (int) $story->id, $pid, false));
    }

    public function voters(Request $request, $id): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $validated = $request->validate([
            'choice' => 'sometimes|nullable|integer|min:0|max:'.(StoryPollService::MAX_OPTIONS - 1),
            'cursor' => 'sometimes|nullable|integer|min:1',
            'limit' => 'sometimes|integer|min:1|max:80',
        ]);

        $pid = (int) $request->user()->profile_id;
        $story = Story::whereProfileId($pid)->whereActive(true)->findOrFail($id);
        $poll = StoryPollService::stored($story->story);
        abort_if(! $poll, 404);

        $limit = (int) ($validated['limit'] ?? 40);
        $query = StoryPollVote::where('story_id', $story->id)->orderByDesc('id');
        if (isset($validated['choice'])) {
            $query->where('choice', (int) $validated['choice']);
        }
        if (! empty($validated['cursor'])) {
            $query->where('id', '<', (int) $validated['cursor']);
        }

        $rows = $query->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        $data = $rows->map(function (StoryPollVote $vote) {
            $account = AccountService::get($vote->profile_id, true);

            return $account ? [
                'id' => (string) $vote->id,
                'choice' => $vote->choice,
                'voted_at' => $vote->created_at?->toIso8601String(),
                'account' => $account,
            ] : null;
        })->filter()->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'next_cursor' => $more ? (string) $rows->last()->id : null,
                'counts' => StoryPollService::counts((int) $story->id, count($poll['options'])),
            ],
        ]);
    }
}
