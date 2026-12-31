<?php

use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

it('saves the play GIFs automatically setting to the account', function () {
    $user = User::factory()->create();
    $user->refresh();

    Passport::actingAs($user, ['read', 'write']);

    $this->getJson('/api/v1.2/settings/accessibility')
        ->assertOk()
        ->assertJsonPath('autoplay_gifs', false);

    $this->putJson('/api/v1.2/settings/accessibility', ['autoplay_gifs' => true])
        ->assertOk()
        ->assertJsonPath('autoplay_gifs', true)
        ->assertJsonPath('reduce_motion', false);

    expect((bool) UserSetting::where('user_id', $user->id)->value('autoplay_gifs'))->toBeTrue();

    $this->getJson('/api/v1.2/settings/accessibility')->assertJsonPath('autoplay_gifs', true);
});

it('rejects a setting that is not a boolean', function () {
    $user = User::factory()->create();
    $user->refresh();

    Passport::actingAs($user, ['read', 'write']);

    $this->putJson('/api/v1.2/settings/accessibility', ['autoplay_gifs' => 'sometimes'])->assertStatus(422);
});

it('tells the web app when the account asks for less motion', function () {
    $user = User::factory()->create();
    $user->refresh();

    $this->withoutVite();

    $this->actingAs($user)->view('webui')->assertSee('data-reduce-motion="0"', false);

    Passport::actingAs($user, ['read', 'write']);
    $this->putJson('/api/v1.2/settings/accessibility', ['reduce_motion' => true])->assertOk();

    $this->actingAs($user)->view('webui')->assertSee('data-reduce-motion="1"', false);
});
