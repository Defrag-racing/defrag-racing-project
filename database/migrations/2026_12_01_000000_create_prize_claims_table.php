<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per prize somebody won: a comps weekly prize or a DefragLive
     * contest prize. The winner gets a private link to it and says how they
     * want the money, and the admin pays it out from that.
     */
    public function up(): void
    {
        Schema::create('prize_claims', function (Blueprint $table) {
            $table->id();
            // CompPayout or DefragliveContest.
            $table->morphs('claimable');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // A DefragLive winner is matched to an account by name and mdd id,
            // which can be wrong. Nothing is sent to that account until the
            // admin confirms it. Comps winners need no confirming.
            $table->timestamp('account_confirmed_at')->nullable();
            // The private link. Anybody with it can fill in the form, which is
            // the point: a DefragLive winner may have no account here.
            $table->string('token', 64)->unique();
            // iban, revolut, crypto, steam, donate
            $table->string('method', 20)->nullable();
            // site, comps, defraglive, next_contest - only for method donate
            $table->string('donate_target', 20)->nullable();
            // Encrypted: an IBAN or a wallet address is nobody else's business.
            $table->text('details')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();

            $table->unique(['claimable_type', 'claimable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prize_claims');
    }
};
