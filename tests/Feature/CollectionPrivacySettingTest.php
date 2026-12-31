<?php

use App\Models\User;
use App\Services\CollectionService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    actingAsApi($this->user);
});

it('shows the collections setting with the privacy settings', function () {
    $this->getJson('/api/v1.2/settings/privacy')
        ->assertOk()
        ->assertJsonPath('can_collect', 'everyone');
});

it('saves the collections setting', function () {
    expect(CollectionService::collectPolicy($this->user->profile_id))->toBe('everyone');

    $this->putJson('/api/v1.2/settings/privacy', ['can_collect' => 'followers'])
        ->assertOk()
        ->assertJsonPath('can_collect', 'followers');

    expect($this->user->settings()->first()->can_collect)->toBe('followers')
        ->and(CollectionService::collectPolicy($this->user->profile_id))->toBe('followers');
});

it('rejects values that are not a collections policy', function () {
    $this->putJson('/api/v1.2/settings/privacy', ['can_collect' => 'nobody'])->assertOk();

    $this->putJson('/api/v1.2/settings/privacy', ['can_collect' => 'anyone'])
        ->assertJsonValidationErrors('can_collect');

    expect($this->user->settings()->first()->can_collect)->toBe('nobody');
});

it('matches what the collections API reports', function () {
    $this->putJson('/api/v1.2/settings/privacy', ['can_collect' => 'nobody'])->assertOk();

    $this->getJson('/api/v1.2/collections/settings')
        ->assertOk()
        ->assertJsonPath('can_collect', 'nobody');
});
