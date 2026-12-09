<?php

namespace App\Mail;

use App\Models\AccountSuspension;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountSuspended extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public AccountSuspension $suspension)
    {
        $this->onQueue('low');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your :domain account is suspended', ['domain' => config('pixelfed.domain.app')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.account.suspended', with: [
            'suspension' => $this->suspension,
            'username' => $this->suspension->user?->username,
            'domain' => config('pixelfed.domain.app'),
            'url' => url('/i/suspended'),
        ]);
    }
}
