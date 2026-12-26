<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesReportedContent;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminNewAutospam extends Mailable
{
    use DescribesReportedContent, Queueable, SerializesModels;

    public $report;

    public function __construct($report)
    {
        $this->report = $report;
    }

    public function envelope(): Envelope
    {
        $post = $this->post();

        return new Envelope(
            subject: __($post ? 'emails.autospam.subject' : 'emails.autospam.subject_other', [
                'id' => $this->report->id,
                'username' => $post['acct'] ?? '',
            ]),
        );
    }

    public function content(): Content
    {
        $post = $this->post();

        return new Content(
            markdown: 'emails.admin.new_autospam',
            with: [
                'id' => $this->report->id,
                'url' => url('/i/admin/autospam?id='.$this->report->id),
                'post' => $post,
                'account' => $this->describeAccount($post['profile_id'] ?? null),
            ],
        );
    }

    /**
     * @return array{acct: string, profile_id: string, text: string, posted: string, media: int}|null
     */
    protected function post(): ?array
    {
        return class_basename((string) $this->report->item_type) === 'Status' ? $this->describePost($this->report->item_id) : null;
    }
}
