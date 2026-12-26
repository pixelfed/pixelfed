<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesReportedContent;
use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Lang;

class AdminNewReport extends Mailable
{
    use DescribesReportedContent, Queueable, SerializesModels;

    public $report;

    public function __construct($report)
    {
        $this->report = $report;
    }

    public function envelope(): Envelope
    {
        $account = $this->describeAccount($this->report->reported_profile_id);

        return new Envelope(
            subject: __('emails.report.subject_'.$this->kind($account), [
                'reason' => $this->reason(),
                'id' => $this->report->id,
                'username' => $account['acct'] ?? '',
            ]),
        );
    }

    public function content(): Content
    {
        $account = $this->describeAccount($this->report->reported_profile_id);
        $reporter = $this->describeAccount($this->report->profile_id);

        return new Content(
            markdown: 'emails.admin.new_report',
            with: [
                'id' => $this->report->id,
                'url' => url('/i/admin/reports?id='.$this->report->id),
                'reason' => $this->reason(),
                'summary' => __('emails.report.text_'.$this->kind($account), ['username' => $account['acct'] ?? '']),
                'reporter' => $reporter['acct'] ?? null,
                'account' => $account,
                'post' => $this->type() === 'Status' ? $this->describePost($this->report->object_id) : null,
                'open' => $this->otherOpenReports(),
            ],
        );
    }

    /**
     * @param  array<string, string>|null  $account
     */
    protected function kind(?array $account): string
    {
        return match (true) {
            $account === null => 'other',
            $this->type() === 'Status' => 'post',
            $this->type() === 'Profile' => 'account',
            default => 'other',
        };
    }

    protected function type(): string
    {
        return class_basename((string) $this->report->object_type);
    }

    protected function reason(): string
    {
        $key = 'emails.report.reasons.'.$this->report->type;

        return __(Lang::has($key) ? $key : 'emails.report.reasons.other');
    }

    protected function otherOpenReports(): int
    {
        if (! $this->report->reported_profile_id) {
            return 0;
        }

        return Report::query()
            ->where('reported_profile_id', $this->report->reported_profile_id)
            ->whereKeyNot($this->report->id)
            ->whereNull('admin_seen')
            ->count();
    }
}
