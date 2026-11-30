<?php

use App\Models\CuratedRegister;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('renders applicant supplied text outside of the vue template on the admin review page', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $admin->refresh();

    $record = new CuratedRegister;
    $record->username = 'applicant';
    $record->email = 'applicant@example.com';
    $record->reason_to_join = "Hi {{_c.constructor('alert(document.domain)')()}} please approve me";
    $record->email_verified_at = now();
    $record->save();

    $response = $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get('/i/admin/curated-onboarding/show/'.$record->id)
        ->assertOk();

    $html = $response->getContent();
    $start = strpos($html, '<div class="col-12 col-md-4" v-pre>');

    expect($start)->not->toBeFalse();

    $reasonAt = strpos($html, '{{_c.constructor(&#039;alert(document.domain)&#039;)()}}');

    expect($reasonAt)->not->toBeFalse()
        ->and($reasonAt)->toBeGreaterThan($start)
        ->and(strpos($html, '<div class="col-12 col-md-8">', $start))->toBeGreaterThan($reasonAt);
});
