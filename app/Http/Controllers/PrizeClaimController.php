<?php

namespace App\Http\Controllers;

use App\Models\CompPayout;
use App\Models\DefragliveContest;
use App\Models\PrizeClaim;
use App\Services\PrizeClaims;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The payout form behind the private link in the "you won" email.
 *
 * No login: the token is the key. A DefragLive winner may have no account
 * here at all, and the admin hands them the same link on Discord.
 */
class PrizeClaimController extends Controller
{
    public function show(PrizeClaim $prizeClaim)
    {
        $prizeClaim->load('claimable', 'user');
        $prize = $prizeClaim->claimable;
        abort_unless($prize, 404);

        $isComps = $prize instanceof CompPayout;

        $settled = $prizeClaim->isSettled();

        $response = Inertia::render('PrizeClaim', [
            'token' => $prizeClaim->token,
            'prize' => [
                'kind' => $isComps ? 'comps' : 'defraglive',
                'title' => $isComps ? ($prize->round?->comp?->title ?? '') : (string) $prize->title,
                'physics' => $isComps ? strtoupper((string) $prize->physics) : null,
                'amount' => $prizeClaim->formattedAmount(),
                'steam_estimate' => $prizeClaim->formattedAmount(round($prizeClaim->amount() * (1 - PrizeClaim::STEAM_TOTAL_LOSS), 2)),
                'winner' => $prizeClaim->winnerName(),
            ],
            'claim' => [
                'state' => $prizeClaim->state(),
                'settled_as' => $this->settledAs($prize),
                'method' => $prizeClaim->method,
                'donate_target' => $prizeClaim->donate_target,
                // Shown back so the winner can correct a typo. Whoever holds
                // the link typed these in the first place.
                'details' => $settled ? (object) [] : ($prizeClaim->details ?? (object) []),
                'submitted_at' => $prizeClaim->submitted_at?->toIso8601String(),
            ],
            'donateTargets' => array_keys(PrizeClaim::DONATE_TARGETS[$prize::class]),
            'crypto' => PrizeClaim::CRYPTO,
        ])->toResponse(request());

        // The token is the whole key. no-referrer keeps the address out of
        // the Referer header of anything the page loads from elsewhere, and
        // search engines must never list it.
        return $response->withHeaders([
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(Request $request, PrizeClaim $prizeClaim)
    {
        $prizeClaim->load('claimable');
        $prize = $prizeClaim->claimable;
        abort_unless($prize, 404);

        if ($prizeClaim->isSettled()) {
            throw ValidationException::withMessages(['method' => __('This prize is already settled.')]);
        }

        $request->merge([
            'iban' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban'))),
            'bic' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('bic'))) ?: null,
            'address' => trim((string) $request->input('address')),
            'steam_login' => trim((string) $request->input('steam_login')),
        ]);

        $method = $request->input('method');
        $network = $request->input('network');

        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(PrizeClaim::METHODS))],
            'holder' => ['exclude_unless:method,iban', 'required', 'string', 'max:120'],
            'iban' => ['exclude_unless:method,iban', 'required', 'regex:/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', function ($attr, $value, $fail) {
                if (! self::ibanChecksumOk($value)) {
                    $fail(__('This IBAN is not valid. Check it for typos.'));
                }
            }],
            'bic' => ['exclude_unless:method,iban', 'nullable', 'regex:/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/'],
            'revolut' => ['exclude_unless:method,revolut', 'required', 'string', 'max:100'],
            'coin' => ['exclude_unless:method,crypto', 'required', Rule::in(array_keys(PrizeClaim::CRYPTO))],
            'network' => ['exclude_unless:method,crypto', 'required', Rule::in(PrizeClaim::CRYPTO[$request->input('coin')] ?? [])],
            'address' => ['exclude_unless:method,crypto', 'required', 'string', function ($attr, $value, $fail) use ($network) {
                if (! self::addressMatchesNetwork($value, (string) $network)) {
                    $fail(__('This address does not look like a :network address.', ['network' => $network]));
                }
            }],
            'steam_login' => ['exclude_unless:method,steam', 'required', 'regex:/^[A-Za-z0-9_]{3,64}$/'],
            'donate_target' => ['exclude_unless:method,donate', 'required', Rule::in(array_keys(PrizeClaim::DONATE_TARGETS[$prize::class]))],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'iban.regex' => __('This IBAN is not valid. Check it for typos.'),
            'bic.regex' => __('This BIC / SWIFT code is not valid.'),
            'steam_login.regex' => __('A Steam login name has only letters, numbers and underscores.'),
        ]);

        $details = array_filter([
            'holder' => $data['holder'] ?? null,
            'iban' => $data['iban'] ?? null,
            'bic' => $data['bic'] ?? null,
            'revolut' => $data['revolut'] ?? null,
            'coin' => $data['coin'] ?? null,
            'network' => $data['network'] ?? null,
            'address' => $data['address'] ?? null,
            'steam_login' => $data['steam_login'] ?? null,
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
        ], fn ($v) => $v !== null && $v !== '');

        $prizeClaim->update([
            'method' => $method,
            'donate_target' => $method === PrizeClaim::METHOD_DONATE ? $data['donate_target'] : null,
            'details' => $details,
            'submitted_at' => now(),
        ]);

        // Giving the prize back moves no money, so nothing waits for the
        // admin: the donation is written now, the same way the prize admin
        // pages write it, and the prize shows as settled.
        if ($method === PrizeClaim::METHOD_DONATE) {
            app(PrizeClaims::class)->settle($prizeClaim->fresh());
        }

        return redirect()->route('prize.claim.show', $prizeClaim->token);
    }

    /** How a settled prize ended, as a key the page translates. */
    private function settledAs($prize): ?string
    {
        if ($prize instanceof CompPayout) {
            return $prize->isResolved() ? ($prize->status === CompPayout::STATUS_PAID ? 'paid' : 'given') : null;
        }

        if ($prize instanceof DefragliveContest && in_array($prize->status, DefragliveContest::RESOLVED_STATUSES, true)) {
            return $prize->status === DefragliveContest::STATUS_PAID ? 'paid' : 'given';
        }

        return null;
    }

    /** ISO 13616 mod-97: catches almost every typo in an IBAN. */
    private static function ibanChecksumOk(string $iban): bool
    {
        $moved = substr($iban, 4) . substr($iban, 0, 4);
        $digits = '';

        foreach (str_split($moved) as $ch) {
            $digits .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }

        $remainder = 0;

        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        return $remainder === 1;
    }

    private static function addressMatchesNetwork(string $address, string $network): bool
    {
        return (bool) match ($network) {
            'TRC20' => preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $address),
            'ERC20', 'BEP20' => preg_match('/^0x[0-9a-fA-F]{40}$/', $address),
            'Bitcoin' => preg_match('/^(bc1[02-9ac-hj-np-z]{11,87}|[13][1-9A-HJ-NP-Za-km-z]{25,34})$/', $address),
            default => false,
        };
    }
}
