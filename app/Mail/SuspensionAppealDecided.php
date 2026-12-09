<?php

namespace App\Mail;

use App\Models\AccountSuspension;
use App\Models\AccountSuspensionAppeal;
use App\Services\AccountSuspensionService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SuspensionAppealDecided extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public AccountSuspensionAppeal $appeal, public AccountSuspension $suspension)
    {
        $this->onQueue('low');
    }

    public function envelope(): Envelope
    {
        $approved = $this->appeal->status === AccountSuspensionAppeal::APPROVED;

        return new Envelope(subject: $approved
            ? __('Your :domain account is back', ['domain' => config('pixelfed.domain.app')])
            : __('Your appeal on :domain was reviewed', ['domain' => config('pixelfed.domain.app')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.account.appeal-decided', with: [
            'approved' => $this->appeal->status === AccountSuspensionAppeal::APPROVED,
            'username' => $this->appeal->user?->username,
            'domain' => config('pixelfed.domain.app'),
            'next' => $this->suspension->appealable && $this->appeal->handled_at
                ? $this->appeal->handled_at->copy()->addDays(AccountSuspensionService::APPEAL_WAIT_DAYS)
                : null,
            'url' => url('/i/suspended'),
            'home' => url('/'),
        ]);
    }
}
