<?php

namespace App\Services;

use App\Mail\PrizeWonMail;
use App\Models\CompPayout;
use App\Models\DefragliveContest;
use App\Models\Notification;
use App\Models\PrizeClaim;
use App\Services\Comps\PrizeFunding;
use App\Services\Comps\PrizePayouts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The private payout link for every prize, and the way back from what the
 * winner filled in to the prize being settled.
 *
 * Before this the admin asked every winner on Discord how they wanted to be
 * paid. Now the winner gets an email with a link to a form, and the admin
 * pays from one list.
 */
class PrizeClaims
{
    /**
     * The claim for a prize, created when missing. Sends the email only when
     * asked and only once.
     */
    public function ensureFor(Model $prize, bool $email = false): PrizeClaim
    {
        $userId = $this->winnerUserId($prize);

        $claim = PrizeClaim::firstOrCreate(
            ['claimable_type' => $prize::class, 'claimable_id' => $prize->getKey()],
            ['user_id' => $userId]
        );

        // A DefragLive winner without an account at the draw may make one
        // later and link their mDd profile. From then on the claim belongs to
        // that account, so the site notification and the email can reach it.
        // Only a suggestion for a contest prize: it stays unconfirmed, and
        // nothing below sends anything to an unconfirmed account.
        if (! $claim->user_id && $userId) {
            $claim->update(['user_id' => $userId]);
        }

        if ($email && $claim->accountConfirmed()) {
            $this->notifyOnSite($claim);

            if (! $claim->emailed_at) {
                $this->sendEmail($claim);
            }
        }

        return $claim;
    }

    /**
     * Give a contest prize to another account, or to nobody, when the draw
     * matched the wrong one.
     *
     * The wrong player already got the link, so the claim gets a new token
     * and the old link stops working. Their notification goes too, and
     * whatever they filled in is dropped: it was never theirs to fill in.
     */
    public function reassign(PrizeClaim $claim, ?int $userId): PrizeClaim
    {
        // The suggested account is the right one: confirm it and keep the
        // link, nothing has been sent to anybody yet.
        if ($userId !== null && $userId === $claim->user_id) {
            $claim->claimable->update(['winner_user_id' => $userId]);
            $claim->update(['account_confirmed_at' => now()]);

            return $claim->refresh();
        }

        $prize = $claim->claimable;

        if (! $prize instanceof DefragliveContest) {
            throw new \InvalidArgumentException('Only a DefragLive contest prize can change its account here.');
        }

        if ($claim->isSettled()) {
            throw new \InvalidArgumentException('This prize is already settled.');
        }

        Notification::where('type', 'prize_won')->where('url', $claim->url())->delete();

        $prize->update(['winner_user_id' => $userId]);

        $claim->update([
            'user_id' => $userId,
            'account_confirmed_at' => $userId ? now() : null,
            'token' => \Illuminate\Support\Str::random(48),
            'method' => null,
            'donate_target' => null,
            'details' => null,
            'submitted_at' => null,
            'emailed_at' => null,
            'contacted_at' => null,
        ]);

        return $claim->refresh();
    }

    /**
     * Tell the winner both ways: the email, and the bell and banner on the
     * site, which still reach a winner whose email went to spam.
     *
     * @return array{email:bool, site:bool}
     */
    public function notifyWinner(PrizeClaim $claim): array
    {
        return [
            'email' => $this->sendEmail($claim),
            'site' => $this->notifyOnSite($claim),
        ];
    }

    /**
     * A "you won a prize" notification for a winner with an account, once per
     * prize. The link is the private one: the notification is only shown to
     * its own user.
     */
    public function notifyOnSite(PrizeClaim $claim): bool
    {
        if (! $claim->accountConfirmed()) {
            return false;
        }

        $url = $claim->url();

        if (Notification::where('type', 'prize_won')->where('url', $url)->exists()) {
            return false;
        }

        Notification::create([
            'user_id' => $claim->user_id,
            'type' => 'prize_won',
            // Amount and what it was for: numbers and names, nothing that
            // needs translating. The sentence around it is translated by the
            // pages that show it.
            'headline' => $claim->formattedAmount() . ' - ' . $claim->sourceLabel(),
            // NOT NULL with no default: strict MySQL on production refuses a
            // row without them.
            'before' => '',
            'after' => '',
            'url' => $url,
        ]);

        $this->markContacted($claim);

        return true;
    }

    /**
     * The first time the winner heard about the link. Later reminders do not
     * move it.
     */
    public function markContacted(PrizeClaim $claim): void
    {
        if (! $claim->contacted_at) {
            $claim->update(['contacted_at' => now()]);
        }
    }

    /**
     * The account a prize belongs to. A contest winner is matched by mdd id
     * too, because the draw only knew the account the winner had back then.
     */
    private function winnerUserId(Model $prize): ?int
    {
        if (! $prize instanceof DefragliveContest) {
            return $prize->user_id;
        }

        if ($prize->winner_user_id) {
            return $prize->winner_user_id;
        }

        return $prize->winner_mdd_id
            ? \App\Models\User::where('mdd_id', $prize->winner_mdd_id)->value('id')
            : null;
    }

    /**
     * A claim for every prize that is still owed, without emailing anybody.
     * The admin page calls it so that prizes from before this existed show up
     * too; whether to email those winners is the admin's call.
     */
    public function syncOpen(): void
    {
        CompPayout::pending()->get()->each(fn (CompPayout $p) => $this->ensureFor($p));

        DefragliveContest::query()
            ->whereNotNull('winner_name')
            ->whereNotIn('status', DefragliveContest::RESOLVED_STATUSES)
            ->get()
            ->each(fn (DefragliveContest $c) => $this->ensureFor($c));
    }

    /**
     * Queue the "you won" email. A failed mail must never stop a draw or a
     * round from finishing, so this only logs.
     */
    public function sendEmail(PrizeClaim $claim): bool
    {
        $email = $claim->accountConfirmed() ? $claim->email() : null;

        if (! $email) {
            return false;
        }

        try {
            Mail::to($email)
                ->locale($claim->user?->locale ?: config('app.locale'))
                ->queue(new PrizeWonMail($claim));
        } catch (\Throwable $e) {
            Log::warning('PrizeClaims: could not queue the prize email', ['claim' => $claim->id, 'error' => $e->getMessage()]);

            return false;
        }

        $claim->update(['emailed_at' => now()]);
        $this->markContacted($claim);

        return true;
    }

    /**
     * Settle the prize the way the winner asked. A payment method means the
     * admin has sent the money; a gift back writes the donation the same way
     * the prize admin pages do.
     *
     * @return array{title:string, body:?string, level:string}
     */
    public function settle(PrizeClaim $claim, ?string $note = null): array
    {
        $prize = $claim->claimable;

        if (! $claim->method) {
            return ['title' => 'Nothing to settle', 'body' => 'The winner has not chosen yet.', 'level' => 'warning'];
        }

        if ($claim->isSettled()) {
            return ['title' => 'Already settled', 'body' => null, 'level' => 'warning'];
        }

        $donate = $claim->method === PrizeClaim::METHOD_DONATE;
        $note = trim((string) $note) ?: ($donate ? 'Given back through the payout form' : 'Paid by ' . PrizeClaim::METHODS[$claim->method]);

        if ($prize instanceof CompPayout) {
            $status = ! $donate ? CompPayout::STATUS_PAID : match ($claim->donate_target) {
                'comps' => CompPayout::STATUS_DONATED_COMPS,
                'defraglive' => CompPayout::STATUS_DONATED_DEFRAGLIVE,
                default => CompPayout::STATUS_DONATED_SITE,
            };

            $payout = app(PrizePayouts::class)->resolve($prize, $status, ['note' => $note]);

            return ['title' => $payout->label(), 'body' => $claim->formattedAmount() . ' for ' . $claim->winnerName() . '.', 'level' => 'success'];
        }

        if ($prize instanceof DefragliveContest) {
            $contests = app(DefragliveContestPrizes::class);

            if (! $donate) {
                return $contests->resolve($prize, DefragliveContest::STATUS_PAID);
            }

            if ($claim->donate_target === 'next_contest') {
                return $contests->resolve($prize, DefragliveContest::STATUS_FORWARDED);
            }

            return $contests->resolve($prize, DefragliveContest::STATUS_DONATED, [
                'create_donation' => true,
                'donation_target' => $claim->donate_target === 'comps' ? 'comps' : 'site',
                'comps_start_comp' => app(PrizeFunding::class)->nextFundableComp(),
                'comps_weeks' => 1,
            ]);
        }

        return ['title' => 'Unknown prize', 'body' => null, 'level' => 'danger'];
    }
}
