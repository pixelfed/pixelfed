<?php

use App\Models\CustomFilter;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(LazilyRefreshDatabase::class);

function keywordMatches(string $keyword, bool $wholeWord, string $content): bool
{
    $user = User::factory()->create()->refresh();
    $filter = CustomFilter::create([
        'title' => 'Filter',
        'context' => ['home'],
        'action' => CustomFilter::ACTION_WARN,
        'profile_id' => $user->profile_id,
    ]);
    $filter->keywords()->create(['keyword' => $keyword, 'whole_word' => $wholeWord]);
    Cache::flush();

    return CustomFilter::applyCachedFilters(
        CustomFilter::getCachedFiltersForAccount($user->profile_id),
        ['content' => $content]
    ) !== [];
}

it('matches whole keywords that start or end with a symbol', function (string $keyword, string $content, bool $expected) {
    expect(keywordMatches($keyword, true, $content))->toBe($expected);
})->with([
    'hashtag' => ['#cat', '<p>My #cat today</p>', true],
    'hashtag at the start' => ['#cat', '#cat', true],
    'longer hashtag' => ['#cat', 'My #category today', false],
    'hashtag without a space before it' => ['#cat', 'black#cat', false],
    'symbol at the end' => ['c++', 'Learning c++ today', true],
    'plain word' => ['cat', 'My #cat today', true],
    'part of a word' => ['cat', 'a category', false],
    'accented word' => ['été', 'cet été, enfin', true],
    'part of an accented word' => ['cat', 'catégorie', false],
    'other alphabets' => ['кот', 'мой кот спит', true],
    'part of a word in another alphabet' => ['кот', 'который час', false],
]);

it('still matches parts of words when whole word is off', function () {
    expect(keywordMatches('#cat', false, 'My #category today'))->toBeTrue();
});
