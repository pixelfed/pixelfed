<?php

use App\Jobs\ModPipeline\HandleSpammerPipeline;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Marking a spammer must not widen post visibility
|--------------------------------------------------------------------------
|
| It limits the profile, takes public posts out of public feeds and adds a
| content warning. Posts that were not public keep their audience.
|
*/

beforeEach(function () {
    $this->spammer = User::factory()->create();
    $this->spammer->refresh();
    $this->statuses = collect(['public', 'unlisted', 'private', 'direct'])->mapWithKeys(fn (string $scope) => [
        $scope => Status::factory()->create(['profile_id' => $this->spammer->profile_id, 'scope' => $scope, 'visibility' => $scope]),
    ]);

    (new HandleSpammerPipeline($this->spammer->profile))->handle();
});

it('keeps the audience of posts that were not public', function () {
    $scopes = $this->statuses->map(fn (Status $status) => [$status->fresh()->scope, $status->fresh()->visibility])->all();

    expect($scopes)->toBe([
        'public' => ['unlisted', 'unlisted'],
        'unlisted' => ['unlisted', 'unlisted'],
        'private' => ['private', 'private'],
        'direct' => ['direct', 'direct'],
    ]);
});

it('marks every post sensitive and limits the profile', function () {
    expect($this->statuses->every(fn (Status $status) => (bool) $status->fresh()->is_nsfw))->toBeTrue();

    $profile = $this->spammer->profile->fresh();

    expect((bool) $profile->unlisted)->toBeTrue()
        ->and((bool) $profile->cw)->toBeTrue()
        ->and((bool) $profile->no_autolink)->toBeTrue();
});
