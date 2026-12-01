<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the winner was first told about the payout link: by email, by the
     * site notification, or by the admin by hand. The public comps and
     * contest pages show "Winner contacted" from it, so nobody reads an
     * unpaid prize as a forgotten one.
     */
    public function up(): void
    {
        Schema::table('prize_claims', function (Blueprint $table) {
            $table->timestamp('contacted_at')->nullable()->after('emailed_at');
        });

        // Claims that already went out before this column existed.
        DB::table('prize_claims')->whereNotNull('emailed_at')->update(['contacted_at' => DB::raw('emailed_at')]);

        foreach (DB::table('prize_claims')->whereNull('contacted_at')->get(['id', 'token']) as $claim) {
            $sent = DB::table('notifications')
                ->where('type', 'prize_won')
                ->where('url', route('prize.claim.show', $claim->token))
                ->min('created_at');

            if ($sent) {
                DB::table('prize_claims')->where('id', $claim->id)->update(['contacted_at' => $sent]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('prize_claims', function (Blueprint $table) {
            $table->dropColumn('contacted_at');
        });
    }
};
