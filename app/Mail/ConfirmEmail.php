<?php

namespace App\Mail;

use App\Models\EmailVerification;
use App\Services\EmailVerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ConfirmEmail extends Mailable
{
    use Queueable, SerializesModels;

    protected $verify;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(EmailVerification $verify)
    {
        $this->verify = $verify;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject(__('emails.confirm.subject'))
            ->markdown('emails.confirm_email')
            ->with([
                'verify' => $this->verify,
                'hours' => EmailVerificationService::LINK_TTL_HOURS,
            ]);
    }
}
