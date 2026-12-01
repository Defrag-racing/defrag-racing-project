<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * How the winner of one prize wants to receive it.
 *
 * The prize itself stays where it was: a CompPayout row or a drawn
 * DefragliveContest. This row only holds the private link, what the winner
 * filled in, and when they were told. Whether the prize is settled is read
 * from the prize, never stored twice.
 */
class PrizeClaim extends Model
{
    public const METHOD_IBAN = 'iban';
    public const METHOD_REVOLUT = 'revolut';
    public const METHOD_CRYPTO = 'crypto';
    public const METHOD_STEAM = 'steam';
    public const METHOD_DONATE = 'donate';

    public const METHODS = [
        self::METHOD_IBAN => 'Bank transfer (IBAN)',
        self::METHOD_REVOLUT => 'Revolut',
        self::METHOD_CRYPTO => 'Crypto',
        self::METHOD_STEAM => 'Steam wallet',
        self::METHOD_DONATE => 'Give it back',
    ];

    /** Where a given-back prize can go, per kind of prize. */
    public const DONATE_TARGETS = [
        CompPayout::class => [
            'site' => 'Website upkeep',
            'comps' => 'Comps prize pool',
            'defraglive' => 'DefragLive contest',
        ],
        DefragliveContest::class => [
            'site' => 'Website upkeep',
            'comps' => 'Comps prize pool',
            'next_contest' => 'Next DefragLive contest',
        ],
    ];

    /** Coin => networks the form offers. */
    public const CRYPTO = [
        'USDT' => ['TRC20', 'ERC20', 'BEP20'],
        'BTC' => ['Bitcoin'],
    ];

    /**
     * Steam wallet goes through plati.market paid with Binance Pay, which adds
     * 6.4 % on top of the "Buy for" price. Worked out with the admin in
     * October 2026.
     */
    public const STEAM_BINANCE_FEE = 1.064;

    /** EUR to RUB as it was in October 2026, only for a first guess. */
    public const STEAM_RUB_PER_EUR = 86;

    /** About what a winner loses to the reseller and the gateway together. */
    public const STEAM_TOTAL_LOSS = 0.10;

    protected $fillable = [
        'claimable_type',
        'claimable_id',
        'user_id',
        'account_confirmed_at',
        'token',
        'method',
        'donate_target',
        'details',
        'submitted_at',
        'emailed_at',
        'contacted_at',
    ];

    protected $casts = [
        'details' => 'encrypted:array',
        'submitted_at' => 'datetime',
        'emailed_at' => 'datetime',
        'contacted_at' => 'datetime',
        'account_confirmed_at' => 'datetime',
    ];

    protected $hidden = ['details', 'token'];

    protected static function booted(): void
    {
        static::creating(function (PrizeClaim $claim) {
            $claim->token ??= Str::random(48);
        });
    }

    public function claimable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function url(): string
    {
        return route('prize.claim.show', $this->token);
    }

    public function isComps(): bool
    {
        return $this->claimable_type === CompPayout::class;
    }

    /**
     * May anything be sent to the account? A comps winner comes straight from
     * the round's results. A contest winner is a guess from a nick and an mdd
     * id until the admin confirms it.
     */
    public function accountConfirmed(): bool
    {
        return $this->user_id !== null && ($this->isComps() || $this->account_confirmed_at !== null);
    }

    public function isSettled(): bool
    {
        $prize = $this->claimable;

        if ($prize instanceof CompPayout) {
            return $prize->isResolved();
        }

        if ($prize instanceof DefragliveContest) {
            return in_array($prize->status, DefragliveContest::RESOLVED_STATUSES, true);
        }

        return false;
    }

    /** waiting, received or settled. */
    public function state(): string
    {
        if ($this->isSettled()) {
            return 'settled';
        }

        return $this->submitted_at ? 'received' : 'waiting';
    }

    /**
     * What the public comps and contest pages may say about a prize that is
     * not settled yet: nothing about the method or the details, only that it
     * is being handled. Null means the winner has not been told yet.
     */
    public function publicStage(): ?string
    {
        if ($this->isSettled()) {
            return null;
        }

        if ($this->submitted_at) {
            return 'received';
        }

        return $this->contacted_at ? 'contacted' : null;
    }

    /**
     * The "Payout form" column on the comps prizes and contest admin lists.
     * Null for a prize settled by hand before the form existed.
     */
    public static function adminStage(?self $claim): ?string
    {
        return match (true) {
            $claim === null => null,
            $claim->isSettled() => 'settled',
            $claim->submitted_at !== null => 'details received',
            $claim->contacted_at !== null => 'waiting for winner',
            default => 'not sent',
        };
    }

    public static function adminStageColor(?string $stage): string
    {
        return match ($stage) {
            'details received' => 'warning',
            'waiting for winner' => 'info',
            'not sent' => 'danger',
            default => 'gray',
        };
    }

    public function amount(): float
    {
        $prize = $this->claimable;

        return (float) ($prize instanceof CompPayout ? $prize->amount : $prize?->prize_amount);
    }

    public function currency(): string
    {
        $prize = $this->claimable;

        return $prize instanceof DefragliveContest ? (string) $prize->prize_currency : 'EUR';
    }

    public function formattedAmount(?float $amount = null): string
    {
        return DefragliveContest::formatPrize($amount ?? $this->amount(), $this->currency());
    }

    /**
     * What the prize was for, in English. The page and the email translate the
     * pieces themselves; this is for the admin.
     */
    public function sourceLabel(): string
    {
        $prize = $this->claimable;

        if ($prize instanceof CompPayout) {
            $comp = $prize->round?->comp;

            return 'Comps ' . ($comp?->title ?? 'round ' . $prize->comp_round_id) . ' (' . strtoupper($prize->physics) . ')';
        }

        if ($prize instanceof DefragliveContest) {
            return 'DefragLive contest: ' . $prize->title;
        }

        return 'Unknown prize';
    }

    /** The winner's name without Quake colour codes. */
    public function winnerName(): string
    {
        $prize = $this->claimable;

        $name = $prize instanceof DefragliveContest
            ? ($prize->winner_name ?? '')
            : ($this->user?->plain_name ?? $this->user?->name ?? '');

        return trim(preg_replace('/\^[0-9A-Za-z]/', '', (string) $name)) ?: 'Unknown';
    }

    public function email(): ?string
    {
        $user = $this->user;

        return $user && $user->hasVerifiedEmail() ? $user->email : null;
    }
}
