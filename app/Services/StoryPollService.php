<?php

namespace App\Services;

use App\Models\Story;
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

        $stored = [
            'question' => $poll['question'],
            'options' => array_slice($options, 0, self::MAX_OPTIONS),
            'box' => is_array($poll['box'] ?? null) ? $poll['box'] : null,
        ];

        if (! empty($poll['remote'])) {
            $stored['remote'] = true;
            $stored['counts'] = is_array($poll['counts'] ?? null) ? array_values($poll['counts']) : null;
            $stored['counted_at'] = is_string($poll['counted_at'] ?? null) ? $poll['counted_at'] : null;
        }

        return $stored;
    }

    public static function forFederation(Story $story): ?array
    {
        $poll = self::stored($story->story);
        if (! $poll || ! empty($poll['remote'])) {
            return null;
        }

        return [
            'type' => 'Question',
            'id' => $story->url().'#poll',
            'name' => $poll['question'],
            'oneOf' => array_map(fn ($title) => ['type' => 'Note', 'name' => $title], $poll['options']),
            'box' => $poll['box'],
        ];
    }

    public static function fromRemote(mixed $question): ?array
    {
        if (! is_array($question) || ($question['type'] ?? null) !== 'Question' || ! is_string($question['name'] ?? null)) {
            return null;
        }

        $name = trim(strip_tags($question['name']));
        $options = [];
        foreach (is_array($question['oneOf'] ?? null) ? $question['oneOf'] : [] as $option) {
            $title = is_array($option) && is_string($option['name'] ?? null) ? trim(strip_tags($option['name'])) : '';
            if ($title !== '') {
                $options[] = mb_substr($title, 0, self::MAX_OPTION);
            }
        }

        if ($name === '' || count($options) < self::MIN_OPTIONS || count($options) > self::MAX_OPTIONS) {
            return null;
        }

        $box = is_array($question['box'] ?? null) ? $question['box'] : [];
        $number = fn (string $key, float $min, float $max, float $fallback) => isset($box[$key]) && is_numeric($box[$key])
            ? round(min(max((float) $box[$key], $min), $max), 4)
            : $fallback;

        return [
            'question' => mb_substr($name, 0, self::MAX_QUESTION),
            'options' => $options,
            'box' => [
                'x' => $number('x', 0, 1, 0.5),
                'y' => $number('y', 0, 1, 0.5),
                'w' => $number('w', 0.05, 1, 0.7),
                'h' => $number('h', 0.02, 1, 0.25),
                'rotation' => (int) $number('rotation', -180, 180, 0),
            ],
            'remote' => true,
            'counts' => null,
            'counted_at' => null,
        ];
    }

    public static function applyRemoteCounts(Story $story, array $counts): bool
    {
        $data = is_array($story->story) ? $story->story : [];
        $poll = self::stored($data);
        if (! $poll || empty($poll['remote']) || count($counts) !== count($poll['options'])) {
            return false;
        }

        $data['poll']['counts'] = array_map(fn ($count) => max(0, (int) $count), array_values($counts));
        $data['poll']['counted_at'] = now()->toDateTimeString();
        $story->story = $data;
        $story->save();

        return true;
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

    /**
     * @return array<int, int>
     */
    public static function remoteCounts(int $storyId, array $poll): array
    {
        $counts = array_fill(0, count($poll['options']), 0);
        foreach (is_array($poll['counts'] ?? null) ? $poll['counts'] : [] as $index => $count) {
            if (array_key_exists((int) $index, $counts)) {
                $counts[(int) $index] = max(0, (int) $count);
            }
        }

        $query = StoryPollVote::where('story_id', $storyId);
        if (! empty($poll['counted_at'])) {
            $query->where('created_at', '>', $poll['counted_at']);
        }
        $rows = $query->selectRaw('choice, count(*) as total')->groupBy('choice')->pluck('total', 'choice');
        foreach ($rows as $choice => $total) {
            if (array_key_exists((int) $choice, $counts)) {
                $counts[(int) $choice] += (int) $total;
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
        $counts = null;
        if ($isAuthor || $voted !== null) {
            $counts = empty($poll['remote'])
                ? self::counts($storyId, count($poll['options']))
                : self::remoteCounts($storyId, $poll);
        }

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
