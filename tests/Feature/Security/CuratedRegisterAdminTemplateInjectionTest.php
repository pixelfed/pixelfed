<?php

use App\Models\CuratedRegister;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('sends applicant supplied text as json and never puts it in the admin page', function () {
    $reason = "Hi {{_c.constructor('alert(document.domain)')()}} please approve me";

    $record = new CuratedRegister;
    $record->username = 'applicant';
    $record->email = 'applicant@example.com';
    $record->reason_to_join = $reason;
    $record->email_verified_at = now();
    $record->save();

    $admin = actingAsAdminApi();

    $response = $this->getJson("/api/v1.2/admin/onboarding/{$record->id}")->assertOk();

    expect($response->headers->get('content-type'))->toStartWith('application/json')
        ->and(json_encode($response->json(), JSON_UNESCAPED_SLASHES))->toContain('_c.constructor');

    $this->actingAs($admin, 'web')
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get('/i/admin/onboarding?id='.$record->id)
        ->assertOk()
        ->assertDontSee('_c.constructor', false);
});
