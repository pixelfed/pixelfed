<?php

use App\Models\Group;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(LazilyRefreshDatabase::class);

it('has the message column group notifications keep their details in', function () {
    expect(Schema::hasColumn('notifications', 'message'))->toBeTrue();
});

it('stores and reads back a group notification message', function () {
    $user = User::factory()->create();
    $user->refresh();

    $notification = new Notification;
    $notification->profile_id = $user->profile_id;
    $notification->actor_id = $user->profile_id;
    $notification->action = 'group:milestone';
    $notification->item_id = 1;
    $notification->item_type = Group::class;
    $notification->message = '100';
    $notification->save();

    $notification->message = 'since:'.now()->toAtomString();
    $notification->save();

    expect(Notification::query()->whereKey($notification->id)->value('message'))->toStartWith('since:');
});
