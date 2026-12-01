<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The admin's answer to a comps demo report. Before this, closing a report
     * told the player nothing: the answer went out on Discord or not at all.
     */
    public function up(): void
    {
        Schema::table('comp_demo_reports', function (Blueprint $table) {
            $table->text('admin_reply')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('comp_demo_reports', function (Blueprint $table) {
            $table->dropColumn('admin_reply');
        });
    }
};
