<?php

use App\Models\Report;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Report Tests
|--------------------------------------------------------------------------
*/

describe('report submission', function () {
    it('creates a report for a status', function () {
        $user = User::factory()->create();
        $user->refresh();
        $other = User::factory()->create();
        $other->refresh();
        $status = Status::factory()->create([
            'profile_id' => $other->profile_id,
            'type' => 'photo',
        ]);

        actingAsApi($user);

        $this->postJson('/api/v1.1/report', [
            'report_type' => 'spam',
            'object_type' => 'post',
            'object_id' => $status->id,
            'message' => 'This is spam content',
        ])
            ->assertOk();

        expect(Report::where('profile_id', $user->profile_id)->exists())->toBeTrue();
    });

    it('rejects report with invalid type', function () {
        $user = User::factory()->create();
        $user->refresh();

        actingAsApi($user);

        $this->postJson('/api/v1.1/report', [
            'report_type' => 'invalid_type',
            'object_type' => 'post',
            'object_id' => 1,
        ])
            ->assertStatus(400);
    });

    it('validates required fields', function () {
        $user = User::factory()->create();
        $user->refresh();

        actingAsApi($user);

        $this->postJson('/api/v1.1/report', [])
            ->assertStatus(400);
    });

    it('requires authentication', function () {
        $this->postJson('/api/v1.1/report', [
            'report_type' => 'spam',
            'object_type' => 'post',
            'object_id' => 1,
        ])->assertUnauthorized();
    });
});
