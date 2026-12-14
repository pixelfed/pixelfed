<?php

namespace App\Services;

use App\Models\StoryPollVote;

class StoryPollService
{
    public const MAX_QUESTION = 60;

    public const MAX_OPTION = 30;

    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 4;

    public static function fromInput(?array $input): ?array
    {
        if (empty($input)) {
            return null;
        }

        return [
            'question' => trim((string) $input['question']),
            'options' => array_values(array_map(fn ($option) => trim((string) $option), $input['options'])),
            'box' => [
                'x' => round((float) $input['x'], 4),
                'y' => round((float) $input['y'], 4),
                'w' => round((float) $input['w'], 4),
                'h' => round((float) $input['h'], 4),
                'rotation' => (int) round((float) ($input['rotation'] ?? 0)),
            ],
        ];
    }

    public static function stored(mixed $data): ?array
    {
        $poll = is_array($data) ? ($data['poll'] ?? null) : null;
        if (! is_array($poll) || ! is_string($poll['question'] ?? null) || ! is_array($poll['options'] ?? null)) {
            return null;
        }

        $options = array_values(array_filter($poll['options'], 'is_string'));
        if (count($options) < self::MIN_OPTIONS) {
            return null;
        }

        return [
            'question' => $poll['question'],
            'options' => array_slice($options, 0, self::MAX_OPTIONS),
            'box' => is_array($poll['box'] ?? null) ? $poll['box'] : null,
        ];
    }

    /**
     * @return array<int, int>
     */
    public static function counts(int $storyId, int $optionCount): array
    {
        $counts = array_fill(0, $optionCount, 0);
        $rows = StoryPollVote::where('story_id', $storyId)
            ->selectRaw('choice, count(*) as total')
            ->groupBy('choice')
            ->pluck('total', 'choice');

        foreach ($rows as $choice => $total) {
            if (array_key_exists((int) $choice, $counts)) {
                $counts[(int) $choice] = (int) $total;
            }
        }

        return $counts;
    }

    public static function choiceOf(int $storyId, int $profileId): ?int
    {
        $choice = StoryPollVote::where('story_id', $storyId)->where('profile_id', $profileId)->value('choice');

        return $choice === null ? null : (int) $choice;
    }

    public static function forViewer(?array $poll, int $storyId, int $viewerId, bool $isAuthor): ?array
    {
        if (! $poll) {
            return null;
        }

        $voted = $isAuthor ? null : self::choiceOf($storyId, $viewerId);
        $counts = $isAuthor || $voted !== null ? self::counts($storyId, count($poll['options'])) : null;

        $options = [];
        foreach ($poll['options'] as $index => $title) {
            $options[] = [
                'title' => $title,
                'votes_count' => $counts === null ? null : $counts[$index],
            ];
        }

        return [
            'question' => $poll['question'],
            'options' => $options,
            'votes_count' => $counts === null ? null : array_sum($counts),
            'voted' => $voted,
            'box' => $poll['box'],
        ];
    }

    public static function vote(int $storyId, int $profileId, int $choice): bool
    {
        $vote = StoryPollVote::createOrFirst(
            ['story_id' => $storyId, 'profile_id' => $profileId],
            ['choice' => $choice],
        );

        return $vote->wasRecentlyCreated;
    }
}
