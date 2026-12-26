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

class WeeklyDigest extends Mailable
{
    use Queueable, SentInBulk;

    /**
     * @param  array<string, mixed>  $digest
     */
    public function __construct(public User $user, public array $digest)
    {
        $this->useLanguageOf($user);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->bulkFrom(),
            subject: trans_choice('emails.digest.subject', $this->digest['likes'], [
                'count' => number_format($this->digest['likes']),
                'name' => config_cache('app.name'),
            ]),
        );
    }

    public function headers(): Headers
    {
        return $this->unsubscribeHeaders(EmailPreferenceService::DIGEST);
    }

    public function content(): Content
    {
        $from = $this->digest['from'];
        $last = $this->digest['to']->copy()->subDay();

        return new Content(
            markdown: 'emails.digest.weekly',
            with: [
                'name' => config_cache('app.name'),
                'from' => $from->isoFormat('MMMM D'),
                'to' => $last->isoFormat($from->isSameMonth($last) ? 'D' : 'MMMM D'),
                'home' => url('/'),
                'settings' => url('/settings/notifications'),
                'unsubscribe' => $this->unsubscribeUrl(EmailPreferenceService::DIGEST),
            ],
        );
    }
}
