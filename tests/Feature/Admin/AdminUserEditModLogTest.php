<?php

use App\Models\ModLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('records the previous bio and website in the mod log', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $admin->refresh();
    $user = User::factory()->create();
    $user->refresh();
    $user->profile->bio = 'Previous bio';
    $user->profile->website = 'https://old.example.com';
    $user->profile->save();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post('/i/admin/users/edit/'.$user->id, [
            'bio' => 'New bio',
            'website' => 'https://new.example.com',
        ])
        ->assertRedirect('/i/admin/users/show/'.$user->id);

    $log = ModLog::where('action', 'admin.user.edit')->latest('id')->firstOrFail();
    $fields = json_decode($log->metadata, true)['fields'];

    expect($fields['bio']['old'])->toBe('Previous bio')
        ->and($fields['website']['old'])->toBe('https://old.example.com');
});
