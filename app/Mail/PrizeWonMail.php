<?php

namespace App\Mail;

use App\Models\CompPayout;
use App\Models\PrizeClaim;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "You won a prize" with the private link to the payout form. Sent in the
 * winner's own language.
 */
class PrizeWonMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public PrizeClaim $claim)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('You won a prize on defrag.racing'));
    }

    public function content(): Content
    {
        $prize = $this->claim->claimable;

        $source = $prize instanceof CompPayout
            ? __('the comps :title (:physics)', [
                'title' => $prize->round?->comp?->title ?? '',
                'physics' => strtoupper((string) $prize->physics),
            ])
            : __('the DefragLive contest ":title"', ['title' => $prize?->title ?? '']);

        return new Content(
            markdown: 'mail.prize-won',
            with: [
                'name' => $this->claim->winnerName(),
                'amount' => $this->claim->formattedAmount(),
                'source' => $source,
                'url' => $this->claim->url(),
            ],
        );
    }
}
