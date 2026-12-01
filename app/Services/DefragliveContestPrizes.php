<?php

namespace App\Services;

use App\Models\DefragliveContest;
use App\Models\SiteDonation;

/**
 * Settles a drawn contest's prize: paid out, donated back by the winner, or
 * rolled over into the next contest's prize pool.
 *
 * It lived inside the "Resolve prize" action of the contest admin. The prize
 * payouts page settles the same prizes, so the logic moved here to exist once.
 */
class DefragliveContestPrizes
{
    /**
     * @param  array{create_donation?:bool, donation_target?:string, comps_start_comp?:int, comps_weeks?:int}  $data
     * @return array{title:string, body:?string, level:string}  what to tell the admin
     */
    public function resolve(DefragliveContest $record, string $resolution, array $data = []): array
    {
        $record->update(['status' => $resolution]);
        $plainWinner = trim(preg_replace('/\^[0-9A-Za-z]/', '', (string) $record->winner_name));

        if ($resolution === DefragliveContest::STATUS_DONATED) {
            if (empty($data['create_donation'])) {
                return ['title' => 'Marked as donated', 'body' => 'No donation record created (checkbox was off).', 'level' => 'success'];
            }
            $toComps = ($data['donation_target'] ?? 'site') === 'comps';
            $contestUrl = url('/defraglive/contest');

            // Credit the prize back as a real site donation so it
            // shows up in the donations progress right away.
            // donor_email matters: isDonor()/getDonationTotal()
            // aggregate a user's donations by email match, so
            // without it the prize wouldn't count toward the
            // winner's donor stats.
            SiteDonation::create([
                'user_id' => $record->winner_user_id,
                'donor_email' => $record->winner?->email,
                'donor_name' => $plainWinner ?: 'DefragLive contest winner',
                'amount' => $record->prize_amount,
                'currency' => $record->prize_currency,
                'donation_date' => now()->toDateString(),
                'note' => "DefragLive contest prize donated back ({$record->title}) - "
                    . $contestUrl,
                'status' => 'approved',
                // The earmark. Left empty for an ordinary
                // donation, because PrizeFunding only counts
                // rows where all three are filled in - a
                // half-filled one would sit in neither pot.
                //
                // Zero and not null: the column is NOT NULL
                // with a default of 0, so a null threw and the
                // prize could not be settled towards the site
                // at all.
                'comps_amount' => $toComps ? $record->prize_amount : 0,
                'comps_weeks' => $toComps ? (int) $data['comps_weeks'] : null,
                'comps_start_comp' => $toComps ? (int) $data['comps_start_comp'] : null,
                // Public, printed under the donor's name on the
                // comps page. The URL is written into the
                // sentence rather than stored beside it; the
                // page pulls it back out and makes the note
                // itself the link.
                'comps_note' => $toComps
                    ? 'Donated winnings from the DefragLive contest - ' . $contestUrl
                    : null,
            ]);

            $where = $toComps
                ? "the comps prize pool, funding weekly {$data['comps_start_comp']}"
                    . ((int) $data['comps_weeks'] > 1 ? " for {$data['comps_weeks']} weeklies" : '')
                : 'the site upkeep';

            return [
                'title' => 'Marked as donated',
                'body' => "Site donation of {$record->prize_amount} {$record->prize_currency} recorded for {$plainWinner}, towards {$where}.",
                'level' => 'success',
            ];
        }

        if ($resolution === DefragliveContest::STATUS_FORWARDED) {
            // Roll the prize into the next contest (same currency,
            // starting after this one; draft or active).
            $next = DefragliveContest::query()
                ->whereNull('winner_name')
                ->whereKeyNot($record->getKey())
                ->where('prize_currency', $record->prize_currency)
                ->whereIn('status', [DefragliveContest::STATUS_DRAFT, DefragliveContest::STATUS_ACTIVE])
                ->where('starts_at', '>=', $record->starts_at)
                ->orderBy('starts_at')
                ->first();

            if ($next) {
                $next->update([
                    'prize_amount' => $next->prize_amount + $record->prize_amount,
                    // Tracked separately so the public page can
                    // show "base + carried over from previous
                    // winners" instead of one opaque number.
                    'carried_over_amount' => $next->carried_over_amount + $record->prize_amount,
                ]);

                return [
                    'title' => 'Marked as forwarded',
                    'body' => "Prize added to \"{$next->title}\" - its pool is now {$next->fresh()->prize_amount} {$next->prize_currency} (of which {$next->fresh()->carried_over_amount} carried over).",
                    'level' => 'success',
                ];
            }

            return [
                'title' => 'Marked as forwarded - but no upcoming contest found',
                'body' => 'Create the next contest and raise its prize manually by this amount.',
                'level' => 'warning',
            ];
        }

        return ['title' => 'Marked as paid', 'body' => null, 'level' => 'success'];
    }
}
