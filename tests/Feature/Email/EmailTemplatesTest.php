<?php

use App\Http\Controllers\AppRegisterController;
use App\Mail\AccountSuspended;
use App\Mail\AdminInviteEmail;
use App\Mail\AdminMessage;
use App\Mail\AdminMessageResponse;
use App\Mail\AdminNewAutospam;
use App\Mail\AdminNewReport;
use App\Mail\ConfirmAppEmail;
use App\Mail\ConfirmEmail;
use App\Mail\ContactAdmin;
use App\Mail\CuratedRegisterAcceptUser;
use App\Mail\CuratedRegisterConfirmEmail;
use App\Mail\CuratedRegisterNotifyAdmin;
use App\Mail\CuratedRegisterNotifyAdminUserResponse;
use App\Mail\CuratedRegisterRejectUser;
use App\Mail\CuratedRegisterRequestDetailsFromUser;
use App\Mail\EmailChange;
use App\Mail\InAppRegisterEmailVerify;
use App\Mail\ParentChildInvite;
use App\Mail\PasswordChange;
use App\Mail\SuspensionAppealDecided;
use App\Mail\UserEmailForgotReminder;
use App\Models\AccountInterstitial;
use App\Models\AccountSuspension;
use App\Models\AccountSuspensionAppeal;
use App\Models\AdminInvite;
use App\Models\Contact;
use App\Models\CuratedRegister;
use App\Models\CuratedRegisterActivity;
use App\Models\EmailVerification;
use App\Models\Media;
use App\Models\ParentalControls;
use App\Models\Report;
use App\Models\Status;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;

uses(LazilyRefreshDatabase::class);

function emailPerson(string $username, array $user = []): User
{
    return User::factory()->create(['username' => $username, 'email' => $username.'@example.com', ...$user])->refresh();
}

function reportedPost(User $author): Status
{
    $status = Status::factory()->photo()->create([
        'profile_id' => $author->profile_id,
        'caption' => 'Last chance!! 90% off designer bags, today only.',
        'rendered' => 'Last chance!! 90% off designer bags, today only.',
        'likes_count' => 5000,
    ]);

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $author->profile_id,
        'user_id' => $author->id,
        'media_path' => 'public/m/reported.jpg',
        'thumbnail_url' => 'https://media.example.com/reported_thumb.jpg',
        'cdn_url' => 'https://media.example.com/reported.jpg',
        'mime' => 'image/jpeg',
        'size' => 100,
        'order' => 1,
    ]);

    return $status;
}

function emailReport(User $reporter, User $reported, ?Status $status = null, string $type = 'spam'): Report
{
    $report = new Report;
    $report->profile_id = $reporter->profile_id;
    $report->user_id = $reporter->id;
    $report->object_id = $status->id ?? $reported->profile_id;
    $report->object_type = $status ? Status::class : 'App\Models\Profile';
    $report->reported_profile_id = $reported->profile_id;
    $report->type = $type;
    $report->save();

    return $report;
}

function emailApplicant(): CuratedRegister
{
    $record = new CuratedRegister;
    $record->username = 'wren';
    $record->email = 'wren@example.com';
    $record->reason_to_join = 'I shoot film and want a quiet place to share it.';
    $record->verify_code = 'abc123';
    $record->save();

    return $record;
}

function applicantActivity(CuratedRegister $record, string $message): CuratedRegisterActivity
{
    $activity = new CuratedRegisterActivity;
    $activity->register_id = $record->id;
    $activity->secret_code = 'xyz789';
    $activity->message = $message;
    $activity->save();

    return $activity->refresh();
}

function emailContact(User $user): Contact
{
    $contact = new Contact;
    $contact->user_id = $user->id;
    $contact->message = 'My uploads get stuck at 100%.';
    $contact->response_requested = true;
    $contact->response = '';
    $contact->save();

    return $contact->refresh();
}

function emailSuspension(User $user, bool $appealable = true): AccountSuspension
{
    $suspension = new AccountSuspension;
    $suspension->user_id = $user->id;
    $suspension->profile_id = $user->profile_id;
    $suspension->reason = 'Repeated spam in comments.';
    $suspension->appealable = $appealable;
    $suspension->ends_at = now()->addDays(14);
    $suspension->save();

    return $suspension->refresh();
}

function emailAppeal(AccountSuspension $suspension, string $status): AccountSuspensionAppeal
{
    $appeal = new AccountSuspensionAppeal;
    $appeal->suspension_id = $suspension->id;
    $appeal->user_id = $suspension->user_id;
    $appeal->message = 'It was not me.';
    $appeal->status = $status;
    $appeal->handled_at = now();
    $appeal->save();

    return $appeal->refresh();
}

dataset('emails', [
    'confirm email' => fn () => new ConfirmEmail(EmailVerification::forceCreate(['user_id' => emailPerson('wren')->id, 'email' => 'wren@example.com', 'user_token' => 'aaa', 'random_token' => 'bbb'])),
    'confirm app email' => fn () => new ConfirmAppEmail(EmailVerification::forceCreate(['user_id' => emailPerson('wren')->id, 'email' => 'wren@example.com', 'user_token' => 'aaa', 'random_token' => 'bbb']), 'https://pixelfed.test/api/v1.1/auth/iarer?ut=a&rt=b'),
    'sign-up code' => fn () => new InAppRegisterEmailVerify('482913'),
    'forgot email' => fn () => new UserEmailForgotReminder(emailPerson('wren')),
    'password changed' => fn () => new PasswordChange(emailPerson('wren')),
    'email changed' => fn () => new EmailChange,
    'suspended' => fn () => new AccountSuspended(emailSuspension(emailPerson('wren'))),
    'suspended without appeal' => fn () => new AccountSuspended(emailSuspension(emailPerson('wren'), false)),
    'appeal approved' => fn () => new SuspensionAppealDecided(emailAppeal($s = emailSuspension(emailPerson('wren')), AccountSuspensionAppeal::APPROVED), $s),
    'appeal declined' => fn () => new SuspensionAppealDecided(emailAppeal($s = emailSuspension(emailPerson('wren')), 'declined'), $s),
    'invite' => fn () => new AdminInviteEmail(AdminInvite::forceCreate(['name' => 'Friends', 'invite_code' => 'code1', 'message' => 'Come share photos with us.', 'max_uses' => 1, 'uses' => 0, 'admin_user_id' => emailPerson('dan')->id])),
    'parental invite' => fn () => new ParentChildInvite(ParentalControls::forceCreate(['parent_id' => emailPerson('dan')->id, 'email' => 'kid@example.com', 'verify_code' => 'code2', 'permissions' => []])),
    'admin message' => fn () => new AdminMessage("Please add alt text to your photos.\nThanks!"),
    'support message' => fn () => new ContactAdmin(emailContact(emailPerson('wren'))),
    'support reply' => fn () => new AdminMessageResponse(emailContact(emailPerson('wren'))),
    'application confirm' => fn () => new CuratedRegisterConfirmEmail(emailApplicant()),
    'application accepted' => fn () => new CuratedRegisterAcceptUser(emailApplicant()),
    'application rejected' => fn () => new CuratedRegisterRejectUser(emailApplicant()),
    'application question' => fn () => new CuratedRegisterRequestDetailsFromUser($r = emailApplicant(), applicantActivity($r, 'Do you have a site we can look at?')),
    'application for staff' => fn () => new CuratedRegisterNotifyAdmin(emailApplicant()),
    'application reply for staff' => fn () => new CuratedRegisterNotifyAdminUserResponse(applicantActivity(emailApplicant(), 'Yes, wren.example.com')),
    'post report' => fn () => new AdminNewReport(emailReport(emailPerson('monowalks'), $a = emailPerson('coupondrops'), reportedPost($a))),
    'account report' => fn () => new AdminNewReport(emailReport(emailPerson('monowalks'), emailPerson('coupondrops'), null, 'impersonation')),
    'autospam' => fn () => new AdminNewAutospam(AccountInterstitial::forceCreate(['user_id' => ($a = emailPerson('coupondrops'))->id, 'type' => 'post.autospam', 'item_type' => Status::class, 'item_id' => reportedPost($a)->id])),
]);

function renderedEmail(Mailable $mail): array
{
    $html = $mail->render();
    $data = (fn () => [$this->markdown, $this->buildViewData()])->call($mail);

    return [$html, (string) app(Markdown::class)->renderText($data[0], $data[1]), (string) $mail->subject];
}

it('sends password resets in the new design', function () {
    $user = emailPerson('wren');
    $message = (new ResetPassword('token123'))->toMail($user);

    expect($message->subject)->toBe('Reset your password');

    $html = (string) $message->render();

    expect($html)->toContain('Choose a new password')
        ->toContain('/password/reset/token123?email=wren%40example.com')
        ->toContain('In 60 minutes')
        ->toContain('@wren');

    if ($dir = getenv('EMAIL_PREVIEW_DIR')) {
        file_put_contents($dir.'/password-reset.html', $html);
        file_put_contents($dir.'/password-reset.txt', (string) app(Markdown::class)->renderText($message->markdown, $message->data()));
    }
});

it('keeps emails from packages readable', function () {
    $message = (new MailMessage)
        ->greeting('Backup finished')
        ->line('Everything was **saved**.')
        ->action('Open dashboard', 'https://pixelfed.test/i/admin')
        ->line('See you tomorrow.');
    $html = (string) $message->render();

    expect($html)->toContain('<strong')->toContain('Open dashboard')->toContain('class="card"')->not->toContain('emails.')->not->toContain('](https');

    if ($dir = getenv('EMAIL_PREVIEW_DIR')) {
        file_put_contents($dir.'/package.html', $html);
    }
});

it('keeps reported photos out of moderation emails', function () {
    $author = emailPerson('coupondrops');
    $html = (new AdminNewReport(emailReport(emailPerson('monowalks'), $author, reportedPost($author))))->render();

    expect($html)->not->toContain('media.example.com')
        ->toContain('1 attachment')
        ->toContain('Kept out of this email.')
        ->toContain('90% off designer bags');
});

it('escapes what people write', function () {
    $contact = emailContact(emailPerson('wren'));
    $contact->message = "<img src=x onerror=alert(1)>\n\n[click me](https://evil.example)";
    $contact->save();

    $html = (new ContactAdmin($contact))->render();

    expect($html)->not->toContain('<img src=x')
        ->not->toContain('href="https://evil.example"')
        ->toContain('&lt;img src=x onerror=alert(1)&gt;');
});

it('says how long the sign-up code really lasts', function () {
    expect(AppRegisterController::VERIFY_CODE_TTL_SECONDS)->toBe(3600)
        ->and((new InAppRegisterEmailVerify('482913'))->render())->toContain('In 1 hour');
});
