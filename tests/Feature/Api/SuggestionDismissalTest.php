<?php

use App\Models\User;
use App\Services\PopularAccountsService;
use App\Services\SuggestionDismissalService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Queue::fake();
    Http::fake();
    PopularAccountsService::forget();

    $this->viewer = User::factory()->create();
    $this->viewer->refresh();

    $this->first = sdmPopular('sdmfirst', 300);
    $this->second = sdmPopular('sdmsecond', 200);
});

function sdmPopular(string $username, int $followers): User
{
    $user = User::factory()->create(['username' => $username]);
    $user->refresh();
    $user->profile->forceFill(['followers_count' => $followers])->save();

    return $user;
}

function sdmSuggested(object $test, User $viewer): array
{
    Passport::actingAs($viewer, ['read']);

    return collect($test->getJson('/api/v1.2/discover/accounts/popular')->assertOk()->json())
        ->pluck('id')
        ->map(fn ($id) => (string) $id)
        ->all();
}

it('leaves a dismissed account out of suggestions', function () {
    expect(sdmSuggested($this, $this->viewer))->toContain((string) $this->first->profile_id);

    Passport::actingAs($this->viewer, ['read', 'write']);
    $this->deleteJson("/api/v1/suggestions/{$this->first->profile_id}")->assertOk()->assertExactJson([]);

    $ids = sdmSuggested($this, $this->viewer);

    expect($ids)->not->toContain((string) $this->first->profile_id)
        ->and($ids)->toContain((string) $this->second->profile_id);
});

it('only hides the suggestion for the person who dismissed it', function () {
    $other = User::factory()->create();
    $other->refresh();

    Passport::actingAs($this->viewer, ['read', 'write']);
    $this->deleteJson("/api/v1/suggestions/{$this->first->profile_id}")->assertOk();

    expect(sdmSuggested($this, $other))->toContain((string) $this->first->profile_id);
});

it('brings a dismissed account back after a year', function () {
    DB::table('suggestion_dismissals')->insert([
        'profile_id' => $this->viewer->profile_id,
        'target_id' => $this->first->profile_id,
        'dismissed_at' => now()->subDays(SuggestionDismissalService::DAYS + 1),
    ]);
    SuggestionDismissalService::forget((int) $this->viewer->profile_id);

    expect(sdmSuggested($this, $this->viewer))->toContain((string) $this->first->profile_id);

    expect(SuggestionDismissalService::prune())->toBe(1)
        ->and(DB::table('suggestion_dismissals')->count())->toBe(0);
});

it('needs the write scope', function () {
    Passport::actingAs($this->viewer, ['read']);

    $this->deleteJson("/api/v1/suggestions/{$this->first->profile_id}")->assertForbidden();

    expect(DB::table('suggestion_dismissals')->count())->toBe(0);
});

it('answers 404 for an unknown account', function () {
    Passport::actingAs($this->viewer, ['read', 'write']);

    $this->deleteJson('/api/v1/suggestions/999999999999')->assertNotFound();
});

it('dismissing again keeps one row and restarts the year', function () {
    Passport::actingAs($this->viewer, ['read', 'write']);
    $this->deleteJson("/api/v1/suggestions/{$this->first->profile_id}")->assertOk();

    DB::table('suggestion_dismissals')->update(['dismissed_at' => now()->subDays(100)]);

    $this->deleteJson("/api/v1/suggestions/{$this->first->profile_id}")->assertOk();

    $row = DB::table('suggestion_dismissals')->first();

    expect(DB::table('suggestion_dismissals')->count())->toBe(1)
        ->and(now()->diffInDays($row->dismissed_at, true))->toBeLessThan(1);
});

it('clears dismissals when either account is deleted', function () {
    SuggestionDismissalService::dismiss((int) $this->viewer->profile_id, (int) $this->first->profile_id);
    SuggestionDismissalService::dismiss((int) $this->second->profile_id, (int) $this->viewer->profile_id);

    SuggestionDismissalService::purgeProfile((int) $this->viewer->profile_id);

    expect(DB::table('suggestion_dismissals')->count())->toBe(0);
});
