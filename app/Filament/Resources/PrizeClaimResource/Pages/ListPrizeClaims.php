<?php

namespace App\Filament\Resources\PrizeClaimResource\Pages;

use App\Filament\Resources\PrizeClaimResource;
use App\Services\PrizeClaims;
use Filament\Resources\Pages\ListRecords;

class ListPrizeClaims extends ListRecords
{
    protected static string $resource = PrizeClaimResource::class;

    /**
     * Prizes from before the payout form existed get their link here, without
     * an email: whether to write to those winners is the admin's call.
     */
    public function mount(): void
    {
        app(PrizeClaims::class)->syncOpen();

        parent::mount();
    }
}
