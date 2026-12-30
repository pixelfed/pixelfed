<?php

namespace App\Services\Groups;

use App\Models\GroupPoll;
use App\Models\GroupPollVote;
use App\Models\GroupPost;
use App\Services\AccountService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Throwable;

class GroupPollService
{
    const MIN_OPTIONS = 2;

    const MAX_OPTIONS = 6;

    const MAX_REMOTE_OPTIONS = 10;

    const MAX_OPTION = 50;

    const MIN_LENGTH = 3600;

    const MAX_LENGTH = 604800;

    const DEFAULT_LENGTH = 86400;

    const VISIBILITY = ['private', 'author', 'public'];

    const VOTERS_PAGE = 40;

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'poll' => 'sometimes|array',
            'poll.options' => 'required_with:poll|array|min:'.self::MIN_OPTIONS.'|max:'.self::MAX_OPTIONS,
            'poll.options.*' => 'required|string|max:'.self::MAX_OPTION,
            'poll.multiple' => 'sometimes|boolean',
            'poll.expires_in' => 'sometimes|integer|min:'.self::MIN_LENGTH.'|max:'.self::MAX_LENGTH,
            'poll.voters' => 'sometimes|string|in:'.implode(',', self::VISIBILITY),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $input
     * @return array{options: array<int, string>, multiple: bool, expires_in: int, voters: string}|null
     */
    public static function fromInput(?array $input): ?array
    {
        if (! $input) {
            return null;
        }

        $options = [];
        $seen = [];

        foreach ((array) ($input['options'] ?? []) as $option) {
            $title = self::clean($option, self::MAX_OPTION);

            if ($title === '') {
                throw ValidationException::withMessages(['poll.options' => 'Fill in every answer or remove the empty one.']);
            }

            $key = mb_strtolower($title);

            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['poll.options' => 'Each answer needs to be different.']);
            }

            $seen[$key] = true;
            $options[] = $title;
        }

        if (count($options) < self::MIN_OPTIONS || count($options) > self::MAX_OPTIONS) {
            throw ValidationException::withMessages(['poll.options' => 'A poll needs 2 to 6 answers.']);
        }

        $voters = (string) ($input['voters'] ?? 'private');

        return [
            'options' => $options,
            'multiple' => filter_var($input['multiple'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'expires_in' => max(self::MIN_LENGTH, min(self::MAX_LENGTH, (int) ($input['expires_in'] ?? self::DEFAULT_LENGTH))),
            'voters' => in_array($voters, self::VISIBILITY, true) ? $voters : 'private',
        ];
    }

    /**
     * @param  array{options: array<int, string>, multiple: bool, expires_in: int, voters: string}  $poll
     */
    public static function create(GroupPost $post, array $poll): GroupPoll
    {
        return GroupPoll::create([
            'group_id' => $post->group_id,
            'group_post_id' => $post->id,
            'profile_id' => $post->profile_id,
            'options' => $poll['options'],
            'counts' => array_fill(0, count($poll['options']), 0),
            'multiple' => $poll['multiple'],
            'voters' => $poll['voters'],
            'voters_count' => 0,
            'expires_at' => now()->addSeconds($poll['expires_in']),
            'remote' => false,
        ]);
    }

    public static function forPost(int|string $postId): ?GroupPoll
    {
        return GroupPoll::query()->where('group_post_id', $postId)->first();
    }

    /**
     * @param  array<int, int|string>  $postIds
     * @return array<int, array<string, mixed>>
     */
    public static function forPosts(array $postIds, ?int $viewer): array
    {
        if (! $postIds) {
            return [];
        }

        $polls = GroupPoll::query()->whereIn('group_post_id', $postIds)->get();

        if ($polls->isEmpty()) {
            return [];
        }

        $own = [];

        if ($viewer) {
            GroupPollVote::query()
                ->whereIn('group_poll_id', $polls->pluck('id')->all())
                ->where('profile_id', $viewer)
                ->orderBy('choice')
                ->get(['group_poll_id', 'choice'])
                ->each(function ($vote) use (&$own) {
                    $own[$vote->group_poll_id][] = $vote->choice;
                });
        }

        $out = [];

        foreach ($polls as $poll) {
            $out[$poll->group_post_id] = self::present($poll, $viewer, $own[$poll->id] ?? []);
        }

        return $out;
    }

    /**
     * @param  array<int, int>  $own
     * @return array<string, mixed>
     */
    public static function present(GroupPoll $poll, ?int $viewer, array $own): array
    {
        $counts = self::counts($poll);
        $options = [];

        foreach (array_values($poll->options ?? []) as $index => $title) {
            $options[] = ['title' => (string) $title, 'votes_count' => $counts[$index] ?? 0];
        }

        return [
            'id' => (string) $poll->id,
            'options' => $options,
            'multiple' => $poll->multiple,
            'voters' => $poll->voters,
            'votes_count' => array_sum($counts),
            'voters_count' => max($poll->voters_count, $counts ? max($counts) : 0),
            'expires_at' => $poll->expires_at?->toJSON(),
            'expired' => $poll->ended(),
            'closed' => $poll->closed_at !== null,
            'voted' => $own !== [],
            'own_votes' => array_values(array_map('intval', $own)),
            'can_see_voters' => self::canSeeVoters($poll, $viewer),
            'remote' => $poll->remote,
        ];
    }

    public static function canSeeVoters(GroupPoll $poll, ?int $viewer): bool
    {
        if ($poll->remote) {
            return false;
        }

        return $poll->voters === 'public' || ($poll->voters === 'author' && $viewer !== null && $viewer === $poll->profile_id);
    }

    /**
     * @param  array<int, mixed>  $choices
     * @return string|null An error to show, or null when it counted.
     */
    public static function vote(GroupPoll $poll, int $profileId, array $choices, bool $named = true, ?string $uri = null, bool $remote = false): ?string
    {
        if ($poll->ended()) {
            return 'This poll has ended.';
        }

        $total = count($poll->options ?? []);
        $picked = [];

        foreach ($choices as $choice) {
            if (! is_numeric($choice) || (int) $choice < 0 || (int) $choice >= $total) {
                return 'Pick one of the answers.';
            }
            $picked[(int) $choice] = true;
        }

        $picked = array_keys($picked);
        sort($picked);

        if (! $picked || (! $poll->multiple && count($picked) !== 1)) {
            return $poll->multiple ? 'Pick at least one answer.' : 'Pick one answer.';
        }

        $existing = GroupPollVote::query()->where('group_poll_id', $poll->id)->where('profile_id', $profileId)->pluck('choice')->all();

        if ($existing && (! $remote || ! $poll->multiple)) {
            return 'You already voted.';
        }

        $added = [];

        foreach (array_diff($picked, array_map('intval', $existing)) as $choice) {
            try {
                GroupPollVote::create([
                    'group_poll_id' => $poll->id,
                    'group_post_id' => $poll->group_post_id,
                    'profile_id' => $profileId,
                    'choice' => $choice,
                    'named' => $named,
                    'uri' => $uri,
                ]);
                $added[] = $choice;
            } catch (QueryException) {
                continue;
            }
        }

        if (! $added) {
            return $existing ? 'You already voted.' : null;
        }

        $poll->remote ? self::bump($poll, $added, ! $existing) : self::recount($poll);

        return null;
    }

    public static function recount(GroupPoll $poll): void
    {
        $counts = array_fill(0, count($poll->options ?? []), 0);

        GroupPollVote::query()
            ->where('group_poll_id', $poll->id)
            ->selectRaw('choice, count(*) as total')
            ->groupBy('choice')
            ->get()
            ->each(function ($row) use (&$counts) {
                if (array_key_exists((int) $row->choice, $counts)) {
                    $counts[(int) $row->choice] = (int) $row->total;
                }
            });

        $poll->counts = $counts;
        $poll->voters_count = (int) GroupPollVote::query()->where('group_poll_id', $poll->id)->distinct()->count('profile_id');
        $poll->save();

        GroupApiService::forgetPost($poll->group_id, $poll->group_post_id);
    }

    /**
     * @param  array<int, int>  $choices
     */
    protected static function bump(GroupPoll $poll, array $choices, bool $newVoter): void
    {
        $counts = self::counts($poll);

        foreach ($choices as $choice) {
            $counts[$choice] = ($counts[$choice] ?? 0) + 1;
        }

        $poll->counts = $counts;
        $poll->voters_count = $poll->voters_count + ($newVoter ? 1 : 0);
        $poll->save();

        GroupApiService::forgetPost($poll->group_id, $poll->group_post_id);
    }

    public static function end(GroupPoll $poll): void
    {
        $now = now();
        $poll->closed_at = $now;

        if ($poll->expires_at === null || $poll->expires_at->isFuture()) {
            $poll->expires_at = $now;
        }

        $poll->save();

        GroupApiService::forgetPost($poll->group_id, $poll->group_post_id);
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, next_cursor: string|null, hidden: int}
     */
    public static function voters(GroupPoll $poll, int $choice, ?string $cursor): array
    {
        $query = GroupPollVote::query()
            ->where('group_poll_id', $poll->id)
            ->where('choice', $choice)
            ->where('named', true)
            ->orderByDesc('id');

        if ($cursor !== null && ctype_digit($cursor)) {
            $query->where('id', '<', (int) $cursor);
        }

        $rows = $query->limit(self::VOTERS_PAGE + 1)->get(['id', 'profile_id', 'created_at']);
        $more = $rows->count() > self::VOTERS_PAGE;
        $rows = $rows->take(self::VOTERS_PAGE);

        $data = $rows->map(function ($row) {
            $account = AccountService::get($row->profile_id, true);

            return $account ? [
                'id' => (string) $row->id,
                'voted_at' => $row->created_at?->toJSON(),
                'account' => $account,
            ] : null;
        })->filter()->values()->all();

        return [
            'data' => $data,
            'next_cursor' => $more ? (string) $rows->last()->id : null,
            'hidden' => $cursor === null
                ? (int) GroupPollVote::query()->where('group_poll_id', $poll->id)->where('choice', $choice)->where('named', false)->count()
                : 0,
        ];
    }

    public static function forget(int|string $postId): void
    {
        $poll = self::forPost($postId);

        if (! $poll) {
            return;
        }

        GroupPollVote::query()->where('group_poll_id', $poll->id)->delete();
        $poll->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public static function questionFields(GroupPoll $poll): array
    {
        $counts = self::counts($poll);
        $options = [];

        foreach (array_values($poll->options ?? []) as $index => $title) {
            $options[] = [
                'type' => 'Note',
                'name' => (string) $title,
                'replies' => ['type' => 'Collection', 'totalItems' => $counts[$index] ?? 0],
            ];
        }

        $fields = [
            'type' => 'Question',
            $poll->multiple ? 'anyOf' : 'oneOf' => $options,
            'votersCount' => $poll->voters_count,
            'voterVisibility' => $poll->voters,
        ];

        if ($poll->expires_at) {
            $fields['endTime'] = $poll->expires_at->toAtomString();
        }

        if ($poll->ended()) {
            $fields['closed'] = ($poll->closed_at ?? $poll->expires_at)?->toAtomString();
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array{options: array<int, string>, counts: array<int, int>, multiple: bool, voters: string, voters_count: int, expires_at: Carbon|null, closed_at: Carbon|null}|null
     */
    public static function fromQuestion(array $object): ?array
    {
        if (($object['type'] ?? null) !== 'Question') {
            return null;
        }

        $multiple = is_array($object['anyOf'] ?? null) && ! is_array($object['oneOf'] ?? null);
        $items = $multiple ? $object['anyOf'] : ($object['oneOf'] ?? null);

        if (! is_array($items) || ! array_is_list($items) || count($items) < self::MIN_OPTIONS || count($items) > self::MAX_REMOTE_OPTIONS) {
            return null;
        }

        $options = [];
        $counts = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                return null;
            }

            $title = self::clean($item['name'] ?? null, 100, true);

            if ($title === '') {
                return null;
            }

            $options[] = $title;
            $total = $item['replies']['totalItems'] ?? 0;
            $counts[] = is_numeric($total) ? max(0, min((int) $total, 100000000)) : 0;
        }

        $voters = is_string($object['voterVisibility'] ?? null) && in_array($object['voterVisibility'], self::VISIBILITY, true)
            ? $object['voterVisibility']
            : 'private';
        $votersCount = is_numeric($object['votersCount'] ?? null) ? max(0, (int) $object['votersCount']) : array_sum($counts);

        return [
            'options' => $options,
            'counts' => $counts,
            'multiple' => $multiple,
            'voters' => $voters,
            'voters_count' => min($votersCount, 100000000),
            'expires_at' => self::time($object['endTime'] ?? null),
            'closed_at' => self::time($object['closed'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function syncRemote(GroupPost $post, array $object): ?GroupPoll
    {
        $data = self::fromQuestion($object);

        if (! $data) {
            return null;
        }

        $poll = self::forPost($post->id) ?? new GroupPoll([
            'group_id' => $post->group_id,
            'group_post_id' => $post->id,
            'profile_id' => $post->profile_id,
            'remote' => true,
        ]);

        if ($poll->exists && $poll->options !== $data['options']) {
            GroupPollVote::query()->where('group_poll_id', $poll->id)->delete();
        }

        $poll->fill($data);
        $poll->remote = true;
        $poll->save();

        GroupApiService::forgetPost($post->group_id, $post->id);

        return $poll;
    }

    /**
     * @param  array<string, mixed>  $note
     */
    public static function recordRemoteVote(GroupPoll $poll, int $profileId, array $note): bool
    {
        $choice = array_search(self::clean($note['name'] ?? null, 100), array_values($poll->options ?? []), true);

        if ($choice === false) {
            return false;
        }

        $named = ($note['voterVisibility'] ?? null) === $poll->voters;
        $uri = is_string($note['id'] ?? null) ? mb_substr($note['id'], 0, 255) : null;

        return self::vote($poll, $profileId, [$choice], $named, $uri, true) === null;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function looksLikeVote(array $object): bool
    {
        return ($object['type'] ?? null) === 'Note'
            && is_string($object['name'] ?? null)
            && isset($object['inReplyTo'])
            && ! isset($object['content'])
            && ! isset($object['attachment']);
    }

    /**
     * @return array<int, int>
     */
    protected static function counts(GroupPoll $poll): array
    {
        $total = count($poll->options ?? []);
        $counts = array_values(array_map('intval', (array) ($poll->counts ?? [])));

        return array_slice(array_pad($counts, $total, 0), 0, $total);
    }

    protected static function clean(mixed $value, int $length, bool $html = false): string
    {
        if (! is_string($value)) {
            return '';
        }

        $value = trim((string) preg_replace('/\s+/u', ' ', $html ? strip_tags($value) : $value));
        $value = (string) preg_replace('/[\p{Cc}\p{Cf}]/u', '', $value);

        return mb_substr($value, 0, $length);
    }

    protected static function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
