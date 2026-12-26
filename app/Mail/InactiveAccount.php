<?php

namespace App\Mail;

use App\Mail\Concerns\SentInBulk;
use App\Models\User;
use App\Services\Email\EmailPreferenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class InactiveAccount extends Mailable
{
    use Queueable, SentInBulk;

    /**
     * @param  array<string, mixed>  $summary
     */
    public function __construct(public User $user, public array $summary)
    {
        $this->useLanguageOf($user);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->bulkFrom(),
            subject: trans_choice('emails.inactive.subject', $this->summary['months'], ['username' => $this->user->username]),
        );
    }

    public function headers(): Headers
    {
        return $this->unsubscribeHeaders(EmailPreferenceService::INACTIVE);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.account.inactive',
            with: [
                'name' => config_cache('app.name'),
                'since' => $this->summary['since']->isoFormat('LL'),
                'home' => url('/'),
                'download' => route('settings.dataexport'),
                'unsubscribe' => $this->unsubscribeUrl(EmailPreferenceService::INACTIVE),
            ],
        );
    }
}
