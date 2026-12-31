<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('sanitizes the bio when an admin edits a user', function () {
    actingAsAdminApi();
    $user = User::factory()->create();
    $user->refresh();

    $this->putJson("/api/v1.2/admin/users/{$user->id}", ['name' => 'Someone', 'website' => null, 'bio' => '<img src=x onerror=alert(1)>Hello <b>world</b>'])
        ->assertOk();

    $bio = (string) $user->profile->fresh()->bio;

    expect($bio)->not->toContain('<img')
        ->and($bio)->not->toContain('onerror')
        ->and($bio)->not->toContain('<b>')
        ->and($bio)->toContain('Hello world');
});

it('clears the bio when an admin submits it empty', function () {
    actingAsAdminApi();
    $user = User::factory()->create();
    $user->refresh();
    $user->profile->bio = 'Old bio';
    $user->profile->save();

    $this->putJson("/api/v1.2/admin/users/{$user->id}", ['name' => 'Someone', 'website' => null, 'bio' => ''])
        ->assertOk();

    expect($user->profile->fresh()->bio)->toBeNull();
});
