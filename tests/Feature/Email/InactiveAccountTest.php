<?php

use App\Jobs\EmailPipeline\SendInactiveAccount;
use App\Mail\InactiveAccount;
use App\Models\Media;
use App\Models\Notification;
use App\Models\Status;
use App\Models\User;
use App\Services\Email\EmailPreferenceService;
use App\Services\Email\InactiveAccountService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    Carbon::setTestNow('2026-12-25 12:00:00');
});

function awayPerson(string $username, string $lastActive = '2026-06-22 12:00:00', array $extra = []): User
{
    return User::factory()->create(['username' => $username, 'email' => $username.'@example.com', 'last_active_at' => $lastActive, ...$extra])->refresh();
}

it('is off by default', function () {
    Queue::fake();
    awayPerson('wren');

    $this->artisan('email:inactive')->assertSuccessful();

    Queue::assertNotPushed(SendInactiveAccount::class);
});

it('emails people once, six to twelve months after they were last here', function () {
    config(['instance.emails.inactive.enabled' => true]);
    Queue::fake();
    $wren = awayPerson('wren');
    awayPerson('recent', '2026-09-01 12:00:00');
    awayPerson('longgone', '2025-11-01 12:00:00');
    awayPerson('suspended', extra: ['status' => 'suspended']);
    awayPerson('unconfirmed', extra: ['email_verified_at' => null]);
    awayPerson('child', extra: ['parent_id' => $wren->id]);
    EmailPreferenceService::set(awayPerson('optedout')->id, EmailPreferenceService::INACTIVE, false);

    $this->artisan('email:inactive')->assertSuccessful();
    $this->artisan('email:inactive')->assertSuccessful();

    Queue::assertPushed(SendInactiveAccount::class, 1);
    Queue::assertPushed(SendInactiveAccount::class, fn ($job) => $job->userId === $wren->id);
});

it('does not send if they came back before it went out', function () {
    config(['instance.emails.inactive.enabled' => true]);
    Mail::fake();
    $wren = awayPerson('wren');
    $wren->forceFill(['last_active_at' => now()])->save();

    SendInactiveAccount::dispatchSync($wren->id);

    Mail::assertNothingSent();
});

it('shares the daily limit', function () {
    config(['instance.emails.inactive.enabled' => true, 'instance.emails.daily_limit' => 1]);
    Queue::fake();
    awayPerson('wren');
    awayPerson('june');

    $this->artisan('email:inactive');

    Queue::assertPushed(SendInactiveAccount::class, 1);
});

it('renders with their own popular photos and no delete button', function () {
    $wren = awayPerson('wren');
    $wren->profile->forceFill(['status_count' => 212])->save();

    foreach (['sand' => 40, 'sky' => 30, 'ledge' => 20, 'bear' => 10] as $file => $likes) {
        $post = Status::factory()->photo()->create(['profile_id' => $wren->profile_id, 'likes_count' => $likes]);
        Media::create(['status_id' => $post->id, 'profile_id' => $wren->profile_id, 'user_id' => $wren->id, 'media_path' => 'public/m/a.jpg', 'thumbnail_url' => 'https://media.example.com/'.$file.'_sq.jpg', 'mime' => 'image/jpeg', 'size' => 1, 'order' => 1]);
    }

    foreach (['like' => 14, 'follow' => 3, 'comment' => 2] as $action => $total) {
        for ($i = 0; $i < $total; $i++) {
            Notification::forceCreate(['profile_id' => $wren->profile_id, 'actor_id' => $wren->profile_id, 'action' => $action, 'created_at' => '2026-08-01 08:00:00', 'updated_at' => '2026-08-01 08:00:00']);
        }
    }

    $mail = new InactiveAccount($wren, InactiveAccountService::build($wren));
    $html = $mail->render();

    $mail->assertHasSubject('It has been 6 months, @wren');

    expect($html)->toContain('Your 212 posts are still here')
        ->toContain('Since June 22, 2026')
        ->toContain('sand_sq.jpg')
        ->not->toContain('bear_sq.jpg')
        ->toContain('/settings/data-export')
        ->and(strtolower($html))->not->toContain('delete');

    if ($dir = getenv('EMAIL_PREVIEW_DIR')) {
        [$view, $data] = (fn () => [$this->markdown, $this->buildViewData()])->call($mail);
        file_put_contents($dir.'/inactive.html', $html);
        file_put_contents($dir.'/inactive.txt', app(Markdown::class)->renderText($view, $data));
    }
});

it('leaves photos out unless there are three to show', function () {
    $wren = awayPerson('wren');
    $post = Status::factory()->photo()->create(['profile_id' => $wren->profile_id, 'likes_count' => 40]);
    Media::create(['status_id' => $post->id, 'profile_id' => $wren->profile_id, 'user_id' => $wren->id, 'media_path' => 'public/m/a.jpg', 'thumbnail_url' => 'https://media.example.com/one.jpg', 'mime' => 'image/jpeg', 'size' => 1, 'order' => 1]);

    expect((new InactiveAccount($wren, InactiveAccountService::build($wren)))->render())->not->toContain('media.example.com');
});

it('has its own unsubscribe link', function () {
    $wren = awayPerson('wren');
    $url = EmailPreferenceService::unsubscribeUrl($wren->id, EmailPreferenceService::INACTIVE);

    $this->get($url)->assertOk()->assertSee('Stop these emails?');
    $this->post($url)->assertRedirect($url);

    expect(EmailPreferenceService::wants($wren->id, EmailPreferenceService::INACTIVE))->toBeFalse();
});
