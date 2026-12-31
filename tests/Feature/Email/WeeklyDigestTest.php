<?php

use App\Jobs\EmailPipeline\SendWeeklyDigest;
use App\Mail\WeeklyDigest;
use App\Models\Follower;
use App\Models\Media;
use App\Models\Notification;
use App\Models\Status;
use App\Models\User;
use App\Services\Email\EmailPhotoService;
use App\Services\Email\EmailPreferenceService;
use App\Services\Email\WeeklyDigestService;
use App\Services\SensitiveProfileService;
use App\Services\SnowflakeService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    Carbon::setTestNow('2026-12-22 12:00:00');
});

function digestPerson(string $username): User
{
    return User::factory()->create(['username' => $username, 'email' => $username.'@example.com'])->refresh();
}

function digestPhoto(User $author, array $status = [], array $media = [], string $at = '2026-12-16 12:00:00'): Status
{
    static $offset = 0;

    $post = Status::factory()->photo()->create([
        'id' => SnowflakeService::byDate(Carbon::parse($at)) + (++$offset),
        'profile_id' => $author->profile_id,
        'caption' => 'Up before the sun for this.',
        'likes_count' => 11,
        ...$status,
    ]);

    Media::create([
        'status_id' => $post->id,
        'profile_id' => $author->profile_id,
        'user_id' => $author->id,
        'media_path' => 'public/m/photo.jpg',
        'thumbnail_url' => 'https://media.example.com/photo_'.$offset.'_thumb.jpg',
        'cdn_url' => 'https://media.example.com/photo_'.$offset.'.jpg',
        'mime' => 'image/jpeg',
        'size' => 100,
        'order' => 1,
        ...$media,
    ]);

    return $post;
}

function digestFollow(User $from, User $to): void
{
    Follower::create(['profile_id' => $from->profile_id, 'following_id' => $to->profile_id]);
    Notification::forceCreate(['profile_id' => $to->profile_id, 'actor_id' => $from->profile_id, 'action' => 'follow', 'created_at' => '2026-12-17 09:00:00', 'updated_at' => '2026-12-17 09:00:00']);
}

function turnOnDigest(User $user): void
{
    config(['instance.emails.digest.enabled' => true]);
    EmailPreferenceService::set($user->id, EmailPreferenceService::DIGEST, true)->forceFill(['digest_sent_at' => '2026-12-14 09:00:00'])->save();
}

it('is off by default for the server and for people', function () {
    Queue::fake();
    $user = digestPerson('wren');

    expect(EmailPreferenceService::enabled(EmailPreferenceService::DIGEST))->toBeFalse()
        ->and(EmailPreferenceService::wants($user->id, EmailPreferenceService::DIGEST))->toBeFalse();

    EmailPreferenceService::set($user->id, EmailPreferenceService::DIGEST, true)->forceFill(['digest_sent_at' => null])->save();
    $this->artisan('email:weekly-digest')->assertSuccessful();
    Queue::assertNotPushed(SendWeeklyDigest::class);
});

it('only emails people who turned it on, once a week', function () {
    Queue::fake();
    $wren = digestPerson('wren');
    digestPerson('june');
    turnOnDigest($wren);

    $this->artisan('email:weekly-digest')->assertSuccessful();
    $this->artisan('email:weekly-digest')->assertSuccessful();

    Queue::assertPushed(SendWeeklyDigest::class, 1);
    Queue::assertPushed(SendWeeklyDigest::class, fn ($job) => $job->userId === $wren->id);

    Carbon::setTestNow('2026-12-28 12:00:00');
    $this->artisan('email:weekly-digest')->assertSuccessful();
    Queue::assertPushed(SendWeeklyDigest::class, 2);
});

it('waits for the next Monday after someone turns it on', function () {
    config(['instance.emails.digest.enabled' => true]);
    Queue::fake();
    EmailPreferenceService::set(digestPerson('wren')->id, EmailPreferenceService::DIGEST, true);

    $this->artisan('email:weekly-digest');
    Queue::assertNotPushed(SendWeeklyDigest::class);

    Carbon::setTestNow('2026-12-28 00:10:00');
    $this->artisan('email:weekly-digest');
    Queue::assertPushed(SendWeeklyDigest::class, 1);
});

it('stops at the daily limit and picks up the next day', function () {
    config(['instance.emails.daily_limit' => 2]);
    Queue::fake();
    foreach (['wren', 'june', 'otto'] as $name) {
        turnOnDigest(digestPerson($name));
    }

    $this->artisan('email:weekly-digest');
    $this->artisan('email:weekly-digest');
    Queue::assertPushed(SendWeeklyDigest::class, 2);

    Carbon::setTestNow('2026-12-23 12:00:00');
    $this->artisan('email:weekly-digest');
    Queue::assertPushed(SendWeeklyDigest::class, 3);
});

it('shows last week and photos from people you follow', function () {
    Mail::fake();
    $wren = digestPerson('wren');
    $june = digestPerson('june');
    $stranger = digestPerson('stranger');
    turnOnDigest($wren);

    foreach (['2026-12-13 23:59:59', '2026-12-14 00:00:00', '2026-12-20 23:59:59', '2026-12-21 00:00:00'] as $at) {
        Notification::forceCreate(['profile_id' => $wren->profile_id, 'actor_id' => $june->profile_id, 'action' => 'like', 'created_at' => $at, 'updated_at' => $at]);
    }

    digestFollow($wren, $june);
    digestFollow($june, $wren);
    digestPhoto($june, ['likes_count' => 1204]);
    digestPhoto($stranger, ['likes_count' => 9000]);
    digestPhoto($june, ['likes_count' => 5000], at: '2026-12-21 12:00:00');

    SendWeeklyDigest::dispatchSync($wren->id);

    Mail::assertSent(WeeklyDigest::class, function (WeeklyDigest $mail) {
        $mail->assertHasSubject('Your week: 2 likes');
        $mail->assertSeeInHtml('December 14 to 20');

        return $mail->hasTo('wren@example.com')
            && $mail->digest['likes'] === 2
            && $mail->digest['followers'] === 1
            && array_column($mail->digest['photos'], 'username') === ['june']
            && $mail->digest['photos'][0]['likes'] === 1204
            && array_column($mail->digest['new_followers'], 'acct') === ['june'];
    });
});

it('falls back to English until a language is translated', function () {
    $wren = digestPerson('wren');
    $wren->forceFill(['language' => 'de-DE'])->save();
    turnOnDigest($wren);
    digestFollow(digestPerson('june'), $wren);

    $mail = new WeeklyDigest($wren, WeeklyDigestService::build($wren));

    expect($mail->locale)->toBe('de-DE')
        ->and($mail->render())->toContain('Your week')->not->toContain('emails.');
});

it('stays quiet when there is nothing to say', function () {
    Mail::fake();
    $wren = digestPerson('wren');
    turnOnDigest($wren);

    SendWeeklyDigest::dispatchSync($wren->id);

    Mail::assertNothingSent();
});

it('skips people who are blocked, suspended or away', function () {
    Mail::fake();
    $wren = digestPerson('wren');
    digestFollow(digestPerson('june'), $wren);
    turnOnDigest($wren);

    $wren->forceFill(['last_active_at' => now()->subMonths(7)])->save();
    SendWeeklyDigest::dispatchSync($wren->id);

    $wren->forceFill(['last_active_at' => now(), 'status' => 'suspended'])->save();
    SendWeeklyDigest::dispatchSync($wren->id);

    $wren->forceFill(['status' => null, 'email_verified_at' => null])->save();
    SendWeeklyDigest::dispatchSync($wren->id);

    Mail::assertNothingSent();
});

it('only ever shows public, non-sensitive photos with more than 10 likes', function (Closure $post, bool $shown) {
    $photo = EmailPhotoService::photo($post(digestPerson('june'))->id);

    expect($photo !== null)->toBe($shown);
})->with([
    '11 likes' => [fn (User $june) => digestPhoto($june), true],
    '10 likes' => [fn (User $june) => digestPhoto($june, ['likes_count' => 10]), false],
    'sensitive' => [fn (User $june) => digestPhoto($june, ['is_nsfw' => true]), false],
    'sensitive photo' => [fn (User $june) => digestPhoto($june, [], ['is_nsfw' => true]), false],
    'content warning' => [fn (User $june) => digestPhoto($june, ['cw_summary' => 'Spider']), false],
    'followers only' => [fn (User $june) => digestPhoto($june, ['scope' => 'private', 'visibility' => 'private']), false],
    'unlisted' => [fn (User $june) => digestPhoto($june, ['scope' => 'unlisted', 'visibility' => 'unlisted']), false],
    'from another server' => [fn (User $june) => digestPhoto($june, ['uri' => 'https://remote.example/p/1']), false],
    'a reply' => [fn (User $june) => digestPhoto($june, ['in_reply_to_id' => 5]), false],
    'webp' => [fn (User $june) => digestPhoto($june, [], ['thumbnail_url' => 'https://media.example.com/a.webp', 'cdn_url' => 'https://media.example.com/a.webp']), false],
    'private account' => [function (User $june) {
        $june->profile->forceFill(['is_private' => true])->save();

        return digestPhoto($june);
    }, false],
    'account marked sensitive' => [function (User $june) {
        SensitiveProfileService::set($june->profile, ['nudity'], null);

        return digestPhoto($june);
    }, false],
]);

it('shows no photos when the server requires an account', function () {
    $post = digestPhoto(digestPerson('june'));
    config(['instance.restricted.enabled' => true]);

    expect(EmailPhotoService::photo($post->id))->toBeNull();
});

it('can be unsubscribed from with one click', function () {
    $wren = digestPerson('wren');
    turnOnDigest($wren);
    digestFollow(digestPerson('june'), $wren);
    $headers = (new WeeklyDigest($wren, WeeklyDigestService::build($wren)))->headers()->text;
    $url = trim($headers['List-Unsubscribe'], '<>');

    expect($headers['List-Unsubscribe-Post'])->toBe('List-Unsubscribe=One-Click');

    $this->get($url)->assertOk()->assertSee('Stop the weekly digest?');
    expect(EmailPreferenceService::wants($wren->id, EmailPreferenceService::DIGEST))->toBeTrue();

    $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertNoContent();
    expect(EmailPreferenceService::wants($wren->id, EmailPreferenceService::DIGEST))->toBeFalse();

    $this->get($url)->assertOk()->assertSee('unsubscribed');
    $this->post(str_replace('signature=', 'signature=0', $url))->assertForbidden();
});

it('unsubscribes with the button and works while the server is restricted', function () {
    config(['instance.restricted.enabled' => true]);
    $wren = digestPerson('wren');
    turnOnDigest($wren);
    $url = EmailPreferenceService::unsubscribeUrl($wren->id, EmailPreferenceService::DIGEST);

    $this->get($url)->assertOk();
    $this->post($url)->assertRedirect($url);

    expect(EmailPreferenceService::wants($wren->id, EmailPreferenceService::DIGEST))->toBeFalse();
});

it('can be tried by an admin while it is off', function () {
    Mail::fake();
    $admin = digestPerson('dan');
    $admin->forceFill(['is_admin' => true])->save();
    digestFollow(digestPerson('june'), $admin);

    $this->artisan('email:weekly-digest --try=dan')->assertSuccessful();
    Mail::assertSent(WeeklyDigest::class, 1);

    $this->artisan('email:weekly-digest --try=june')->assertFailed();
    Mail::assertSent(WeeklyDigest::class, 1);
});

it('sends through the bulk mailer when one is set', function () {
    config(['instance.emails.mailer' => 'bulk', 'instance.emails.from' => 'news@mail.pixelfed.test', 'mail.mailers.bulk.transport' => 'array']);
    $wren = digestPerson('wren');
    turnOnDigest($wren);
    digestFollow(digestPerson('june'), $wren);

    SendWeeklyDigest::dispatchSync($wren->id);

    $sent = app('mail.manager')->mailer('bulk')->getSymfonyTransport()->messages();

    expect($sent)->toHaveCount(1)
        ->and($sent[0]->getOriginalMessage()->getFrom()[0]->getAddress())->toBe('news@mail.pixelfed.test')
        ->and($sent[0]->getOriginalMessage()->getHeaders()->has('List-Unsubscribe'))->toBeTrue();
});

it('renders the full digest', function () {
    $wren = digestPerson('wren');
    turnOnDigest($wren);

    foreach (['june' => ['balloons', 1204, 'Up before the sun for this. Worth it.'], 'monowalks' => ['larch', 877, ''], 'tidepool' => ['manatee', 655, ''], 'ines' => ['berries', 512, ''], 'kestrel' => ['moth', 498, '']] as $name => [$file, $likes, $caption]) {
        $author = digestPerson($name);
        digestFollow($wren, $author);
        digestPhoto($author, ['likes_count' => $likes, 'caption' => $caption], ['thumbnail_url' => 'https://media.example.com/'.$file.'_sq.jpg', 'caption' => 'A photo by '.$name]);
    }

    foreach (['otto', 'fernhill', 'skylark', 'saltmarsh'] as $name) {
        digestFollow(digestPerson($name), $wren);
    }

    for ($i = 0; $i < 128; $i++) {
        Notification::forceCreate(['profile_id' => $wren->profile_id, 'actor_id' => $wren->profile_id, 'action' => $i < 9 ? 'comment' : 'like', 'created_at' => '2026-12-18 08:00:00', 'updated_at' => '2026-12-18 08:00:00']);
    }

    $mail = new WeeklyDigest($wren, WeeklyDigestService::build($wren));
    $html = $mail->render();

    expect($html)->toContain('From people you follow')
        ->toContain('balloons_sq.jpg')
        ->toContain('No tracking pixels')
        ->and(substr_count($html, 'media.example.com'))->toBe(5)
        ->and(substr_count($html, '/img/email/person.png'))->toBe(3);

    if ($dir = getenv('EMAIL_PREVIEW_DIR')) {
        [$view, $data] = (fn () => [$this->markdown, $this->buildViewData()])->call($mail);
        file_put_contents($dir.'/digest.html', $html);
        file_put_contents($dir.'/digest.txt', 'Subject: '.$mail->subject."\n\n".app(Markdown::class)->renderText($view, $data));
    }

    [$view, $data] = (fn () => [$this->markdown, $this->buildViewData()])->call($mail);
    expect((string) app(Markdown::class)->renderText($view, $data))->toContain('Unsubscribe: '.EmailPreferenceService::unsubscribeUrl($wren->id, EmailPreferenceService::DIGEST));
});
