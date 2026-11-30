<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('sanitizes the bio when an admin edits a user', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $admin->refresh();
    $user = User::factory()->create();
    $user->refresh();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post('/i/admin/users/edit/'.$user->id, [
            'bio' => '<img src=x onerror=alert(1)>Hello <b>world</b>',
        ])
        ->assertRedirect('/i/admin/users/show/'.$user->id);

    $bio = (string) $user->profile->fresh()->bio;

    expect($bio)->not->toContain('<img')
        ->and($bio)->not->toContain('onerror')
        ->and($bio)->not->toContain('<b>')
        ->and($bio)->toContain('Hello world');
});

it('clears the bio when an admin submits it empty', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $admin->refresh();
    $user = User::factory()->create();
    $user->refresh();
    $user->profile->bio = 'Old bio';
    $user->profile->save();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post('/i/admin/users/edit/'.$user->id, [
            'bio' => '',
        ])
        ->assertRedirect('/i/admin/users/show/'.$user->id);

    expect($user->profile->fresh()->bio)->toBeNull();
});
