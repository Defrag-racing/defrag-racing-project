<?php

namespace App\Services\Comps;

use App\Mail\CompReportReplyMail;
use App\Models\CompDemoReport;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The admin's answer to a comps demo report, sent to the player who wrote it.
 *
 * The player gets it three ways: the bell and the header on the site, an
 * email, and the "My comps reports" page, which keeps every answer.
 */
class CompReportReplies
{
    public function reply(CompDemoReport $report, string $text): void
    {
        $text = trim($text);

        if ($text === '') {
            return;
        }

        $report->update(['admin_reply' => $text]);

        $reporter = $report->reporter;

        if (! $reporter) {
            return;
        }

        $url = route('comps.reports');

        Notification::create([
            'user_id' => $reporter->id,
            'type' => 'comps_report_reply',
            // The demo the report was about: a file name, nothing to
            // translate. The sentence around it is translated by the pages
            // that show it. The answer itself is on the reports page and in
            // the email, because it does not fit in 255 characters.
            'headline' => Str::limit($this->demoName($report), 250, ''),
            // NOT NULL with no default: strict MySQL on production refuses a
            // row without them.
            'before' => '',
            'after' => '',
            'url' => $url,
        ]);

        if (! $reporter->email || ! $reporter->hasVerifiedEmail()) {
            return;
        }

        try {
            Mail::to($reporter->email)
                ->locale($reporter->locale ?: config('app.locale'))
                ->queue(new CompReportReplyMail($report));
        } catch (\Throwable $e) {
            Log::warning('CompReportReplies: could not queue the reply email', ['report' => $report->id, 'error' => $e->getMessage()]);
        }
    }

    public function demoName(CompDemoReport $report): string
    {
        return $report->demo?->original_filename
            ?? $report->submission?->demo?->original_filename
            ?? 'comps demo';
    }
}
