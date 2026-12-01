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
        // The source is in the subject too: a player who wins several rounds
        // must see which one each email is about before opening it.
        $prize = $this->claim->claimable;

        $label = $prize instanceof CompPayout
            ? __('Comps :title (:physics)', [
                'title' => $prize->round?->comp?->title ?? '',
                'physics' => strtoupper((string) $prize->physics),
            ])
            : __('DefragLive contest: :title', ['title' => $prize?->title ?? '']);

        return new Envelope(subject: __('Your prize: :amount - :source', [
            'amount' => $this->claim->formattedAmount(),
            'source' => $label,
        ]));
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
                'map' => $prize instanceof CompPayout
                    ? $prize->round?->mapFor((string) $prize->physics)?->map?->name
                    : null,
            ],
        );
    }
}
