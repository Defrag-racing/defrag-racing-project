<?php

namespace App\Mail;

use App\Models\CompDemoReport;
use App\Services\Comps\CompReportReplies;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * An admin answered a comps demo report. Sent in the player's own language;
 * the answer itself is in the language the admin wrote it in.
 */
class CompReportReplyMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public CompDemoReport $report)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('An admin answered your comps report'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.comp-report-reply',
            with: [
                'name' => $this->report->reporter?->plain_name ?? '',
                'demo' => app(CompReportReplies::class)->demoName($this->report),
                'reason' => (string) $this->report->reason,
                'reply' => (string) $this->report->admin_reply,
                'url' => route('comps.reports'),
            ],
        );
    }
}
