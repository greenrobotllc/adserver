<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liberty ad exchange: the network may answer with an exchange ad, which
 * rewards the player but earns credits instead of money. Exchange fills are
 * counted apart so they stay out of measured eCPM, and a Liberty source can
 * refuse them (so a lower paid source still gets its turn).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rewarded_sources', function (Blueprint $table) {
            $table->boolean('allow_exchange')->default(true);
        });

        Schema::table('rewarded_daily_stats', function (Blueprint $table) {
            $table->unsignedBigInteger('exchange_fills')->default(0);
            $table->unsignedBigInteger('credits_earned_micros')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('rewarded_daily_stats', fn (Blueprint $t) => $t->dropColumn(['exchange_fills', 'credits_earned_micros']));
        Schema::table('rewarded_sources', fn (Blueprint $t) => $t->dropColumn('allow_exchange'));
    }
};
