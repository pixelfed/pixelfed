<?php

use App\Models\Avatar;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

describe('fix:avatars command', function () {
    it('resets generated svg avatars to the default image', function () {
        $user = User::factory()->create();
        $user->refresh();

        $avatar = Avatar::updateOrCreate(
            ['profile_id' => $user->profile_id],
            ['media_path' => 'public/avatars/00/00/avatar.svg', 'change_count' => 0]
        );

        $this->artisan('fix:avatars')->assertExitCode(0);

        $avatar->refresh();
        expect($avatar->media_path)->toBe('public/avatars/default.jpg');
        expect($avatar->change_count)->toBe(1);
    });
});
