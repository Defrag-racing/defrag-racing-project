<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PrizeClaimResource\Pages;
use App\Models\CompPayout;
use App\Models\DefragliveContest;
use App\Models\PrizeClaim;
use App\Services\PrizeClaims;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every prize still owed, from comps and from the DefragLive contest, with
 * what each winner filled in on the payout form. The admin pays from here.
 */
class PrizeClaimResource extends Resource
{
    protected static ?string $model = PrizeClaim::class;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationLabel = 'Prize payouts';

    protected static ?string $navigationGroup = 'Contests';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'prize payout';

    public static function canCreate(): bool
    {
        return false;
    }

    /** Winners who filled in the form and wait for their money. */
    public static function getNavigationBadge(): ?string
    {
        $n = static::openQuery(PrizeClaim::query())->whereNotNull('submitted_at')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** Claims whose prize is not settled yet. */
    public static function openQuery(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereHasMorph('claimable', [CompPayout::class], fn (Builder $p) => $p->where('status', CompPayout::STATUS_PENDING))
            ->orWhereHasMorph('claimable', [DefragliveContest::class], fn (Builder $c) => $c->whereNotIn('status', DefragliveContest::RESOLVED_STATUSES)));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['claimable', 'user']))
            ->defaultSort('submitted_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('winner')
                    ->label('Winner')
                    ->state(fn (PrizeClaim $r) => $r->winnerName())
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('account')
                    ->label('Account')
                    ->state(fn (PrizeClaim $r) => match (true) {
                        $r->user_id === null => 'none',
                        $r->accountConfirmed() => $r->user?->plain_name,
                        default => 'suggested: ' . $r->user?->plain_name,
                    })
                    ->color(fn (PrizeClaim $r) => $r->user_id && ! $r->accountConfirmed() ? 'warning' : null)
                    ->description(fn (PrizeClaim $r) => $r->user_id && ! $r->accountConfirmed() ? 'not confirmed - nothing is sent' : null),
                Tables\Columns\TextColumn::make('source')
                    ->label('Prize')
                    ->state(fn (PrizeClaim $r) => $r->sourceLabel())
                    ->wrap(),
                Tables\Columns\TextColumn::make('amount')
                    ->label('Amount')
                    ->state(fn (PrizeClaim $r) => $r->formattedAmount()),
                Tables\Columns\TextColumn::make('state')
                    ->label('State')
                    ->badge()
                    ->state(fn (PrizeClaim $r) => $r->state())
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'waiting' => 'Waiting for winner',
                        'received' => 'Details received',
                        default => 'Settled',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'waiting' => 'gray',
                        'received' => 'warning',
                        default => 'success',
                    }),
                Tables\Columns\TextColumn::make('method')
                    ->label('Wants')
                    ->formatStateUsing(fn (?string $state, PrizeClaim $r) => $state === PrizeClaim::METHOD_DONATE
                        ? 'Give back: ' . (PrizeClaim::DONATE_TARGETS[$r->claimable_type][$r->donate_target] ?? $r->donate_target)
                        : (PrizeClaim::METHODS[$state] ?? '-'))
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('emailed')
                    ->label('Email')
                    ->state(fn (PrizeClaim $r) => match (true) {
                        $r->emailed_at !== null => 'sent ' . $r->emailed_at->diffForHumans(),
                        $r->user_id === null => 'no account - send the link',
                        ! $r->accountConfirmed() => 'confirm the account first',
                        $r->email() !== null => 'not sent',
                        default => 'no verified email',
                    })
                    ->color(fn (PrizeClaim $r) => $r->emailed_at ? 'gray' : ($r->accountConfirmed() && $r->email() ? 'warning' : 'danger')),
                Tables\Columns\TextColumn::make('contacted_at')
                    ->label('Contacted')
                    ->since()
                    ->placeholder('not yet'),
                Tables\Columns\TextColumn::make('submitted_at')
                    ->label('Filled in')
                    ->since()
                    ->sortable()
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('open')
                    ->label('Prize')
                    ->placeholder('All')
                    ->trueLabel('Still owed')
                    ->falseLabel('Settled')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query) => static::openQuery($query),
                        false: fn (Builder $query) => $query->whereNotIn('id', static::openQuery(PrizeClaim::query())->select('id')),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->actions([
                Tables\Actions\Action::make('details')
                    ->label('Details')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->visible(fn (PrizeClaim $r) => $r->submitted_at !== null)
                    ->modalHeading(fn (PrizeClaim $r) => $r->winnerName() . ' - ' . $r->formattedAmount())
                    ->modalContent(fn (PrizeClaim $r) => view('filament.prize-claims.details', ['claim' => $r]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Tables\Actions\Action::make('link')
                    ->label('Link')
                    ->icon('heroicon-o-link')
                    ->color('gray')
                    ->modalHeading('Private payout link')
                    ->modalContent(fn (PrizeClaim $r) => view('filament.prize-claims.link', ['claim' => $r]))
                    // A winner without an account gets the link from the
                    // admin by hand. This button is how the public pages
                    // learn that the winner was contacted.
                    ->modalSubmitAction(fn (\Filament\Actions\StaticAction $action, PrizeClaim $record) => $record->contacted_at || $record->isSettled()
                        ? false
                        : $action->label('I sent this link to the winner'))
                    ->action(function (PrizeClaim $record) {
                        app(PrizeClaims::class)->markContacted($record);
                        Notification::make()->title('Marked as contacted')->success()->send();
                    })
                    ->modalCancelActionLabel('Close'),

                Tables\Actions\Action::make('notify')
                    ->label(fn (PrizeClaim $r) => $r->emailed_at ? 'Notify again' : 'Notify winner')
                    ->icon('heroicon-o-envelope')
                    ->color('info')
                    ->visible(fn (PrizeClaim $r) => $r->accountConfirmed() && ! $r->isSettled())
                    ->requiresConfirmation()
                    ->modalDescription(fn (PrizeClaim $r) => 'Sends the "you won" notification on the site'
                        . ($r->email() ? ' and the email with the private link to ' . $r->email() : ' (no verified email, so no email)') . '.')
                    ->action(function (PrizeClaim $record) {
                        $record->update(['emailed_at' => null]);
                        $done = app(PrizeClaims::class)->notifyWinner($record);

                        Notification::make()
                            ->status($done['email'] || $done['site'] ? 'success' : 'warning')
                            ->title('Winner notified')
                            ->body(($done['email'] ? 'Email queued. ' : 'No email sent. ')
                                . ($done['site'] ? 'Site notification created.' : 'Site notification already there.'))
                            ->send();
                    }),

                // The draw matches the winner to an account by name and mdd id.
                // When it picked the wrong one, this moves the prize, and the
                // old private link stops working.
                Tables\Actions\Action::make('reassign')
                    ->label(fn (PrizeClaim $r) => $r->accountConfirmed() ? 'Change account' : 'Confirm account')
                    ->icon('heroicon-o-user-circle')
                    ->color(fn (PrizeClaim $r) => $r->accountConfirmed() ? 'gray' : 'warning')
                    ->visible(fn (PrizeClaim $r) => $r->claimable_type === DefragliveContest::class && ! $r->isSettled())
                    ->modalHeading(fn (PrizeClaim $r) => 'Account for ' . $r->winnerName())
                    ->modalDescription('Keep the suggested account to confirm it; the link stays the same. Pick another account and the old private link stops working, the old account loses its notification, and anything filled in so far is cleared. Then use Notify winner.')
                    ->form([
                        Forms\Components\Select::make('user_id')
                            ->label('Account')
                            ->placeholder('No account (send the link by hand)')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search) => \App\Models\User::query()
                                ->where(fn ($query) => $query->where('plain_name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%")
                                    ->orWhere('mdd_id', $search))
                                ->limit(20)
                                ->get()
                                ->mapWithKeys(fn ($u) => [$u->id => $u->plain_name . ($u->mdd_id ? " (mdd {$u->mdd_id})" : ' (no mdd)')])
                                ->all())
                            ->getOptionLabelUsing(fn ($value) => optional(\App\Models\User::find($value), fn ($u) => $u->plain_name . ($u->mdd_id ? " (mdd {$u->mdd_id})" : '')))
                            ->default(fn (PrizeClaim $r) => $r->user_id),
                    ])
                    ->action(function (PrizeClaim $record, array $data) {
                        try {
                            $claim = app(PrizeClaims::class)->reassign($record, $data['user_id'] ? (int) $data['user_id'] : null);
                        } catch (\InvalidArgumentException $e) {
                            Notification::make()->danger()->title('Not changed')->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()
                            ->title('Account saved')
                            ->body($claim->user_id ? 'Confirmed: ' . $claim->user?->plain_name . '. Use Notify winner to tell them.' : 'No account now. Send the new link by hand.')
                            ->send();
                    }),

                Tables\Actions\Action::make('settle')
                    ->label(fn (PrizeClaim $r) => $r->method === PrizeClaim::METHOD_DONATE ? 'Record the gift' : 'Mark paid')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PrizeClaim $r) => $r->state() === 'received')
                    ->modalDescription(fn (PrizeClaim $r) => $r->method === PrizeClaim::METHOD_DONATE
                        ? 'Settles the prize as given back to: ' . (PrizeClaim::DONATE_TARGETS[$r->claimable_type][$r->donate_target] ?? $r->donate_target) . '. The donation is written the same way the prize pages do it.'
                        . ($r->donate_target === 'comps' && $r->currency() !== 'EUR'
                            ? ' The comps pool is counted in EUR, but this prize is in ' . $r->currency() . ': it goes in as ' . number_format($r->amount(), 2) . ' EUR.'
                            : '')
                        : 'Settles the prize as paid by ' . PrizeClaim::METHODS[$r->method] . '. Do this after the money is sent.')
                    ->form([
                        Forms\Components\TextInput::make('note')
                            ->label('Note (admin only)')
                            ->maxLength(255)
                            ->helperText('The transfer reference, for example. Left empty, it says how it was paid.'),
                    ])
                    ->action(function (PrizeClaim $record, array $data) {
                        try {
                            $told = app(PrizeClaims::class)->settle($record, $data['note'] ?? null);
                        } catch (\InvalidArgumentException $e) {
                            Notification::make()->danger()->title('Not settled')->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->title($told['title'])->body($told['body'])->status($told['level'])->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPrizeClaims::route('/'),
        ];
    }
}
