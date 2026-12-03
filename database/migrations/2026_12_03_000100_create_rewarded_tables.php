<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rewarded ads (docs: liberty-ads-sdk/docs/PROTOCOL.md).
 *
 * A rewarded zone is what a game asks for. It holds a waterfall of sources:
 * the Liberty ad network (server to server), house / cross-promotion ads
 * issued by this adserver, and client-side SDK networks (iOS/Android only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rewarded_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('public_key', 40)->unique();       // rz_…, shipped inside the game
            $table->text('secret');                            // encrypted; signs receipts and callbacks
            $table->string('reward_type', 40)->default('coins');
            $table->unsignedInteger('reward_amount')->default(1);
            $table->unsignedSmallInteger('rewards_per_device_per_day')->default(20);
            $table->string('callback_url', 2048)->nullable();  // server-side verification
            $table->boolean('auto_order')->default(false);     // order waterfall by measured eCPM
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('rewarded_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rewarded_zone_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                        // liberty | house | client
            $table->string('name');
            $table->unsignedSmallInteger('priority')->default(10); // lower runs first
            $table->unsignedSmallInteger('weight')->default(1);    // tie-break within a priority
            $table->boolean('enabled')->default(true);
            $table->unsignedBigInteger('floor_ecpm_micros')->default(0); // assumed eCPM until measured

            // liberty: the network's rewarded unit key (ru_…)
            $table->string('network_unit_key', 64)->nullable();

            // client: a third-party SDK the app runs itself (iOS/Android)
            $table->string('client_network', 40)->nullable();
            $table->string('client_unit_id')->nullable();
            $table->string('client_platforms')->nullable();    // comma list: ios,android

            // house: a creative served by this adserver
            $table->string('format', 10)->nullable();          // video | image
            $table->string('media_url', 2048)->nullable();
            $table->string('media_type', 60)->nullable();
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->unsignedSmallInteger('min_view_seconds')->nullable();
            $table->string('headline', 90)->nullable();
            $table->string('body', 200)->nullable();
            $table->string('cta', 25)->nullable();
            $table->string('icon_url', 2048)->nullable();
            $table->string('advertiser', 60)->nullable();
            $table->string('landing_url', 2048)->nullable();
            $table->timestamps();

            $table->index(['rewarded_zone_id', 'enabled', 'priority']);
        });

        Schema::create('rewarded_impressions', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('rewarded_zone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rewarded_source_id')->constrained()->cascadeOnDelete();
            $table->uuid('device_id');
            $table->string('platform', 20);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_id', 128)->nullable();
            $table->string('custom_data', 1024)->nullable();
            $table->unsignedSmallInteger('min_view_seconds');
            $table->timestamp('expires_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->string('transaction_id', 40)->nullable()->unique();
            $table->timestamps();

            $table->index(['rewarded_zone_id', 'device_id', 'completed_at'], 'rewarded_imp_zone_device_done');
            $table->index('expires_at');
        });

        Schema::create('rewarded_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('rewarded_zone_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('rewarded_source_id')->default(0); // 0 = requests with no fill
            $table->unsignedBigInteger('requests')->default(0);
            $table->unsignedBigInteger('fills')->default(0);
            $table->unsignedBigInteger('starts')->default(0);
            $table->unsignedBigInteger('completions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('revenue_micros')->default(0);
            $table->timestamps();

            $table->unique(['date', 'rewarded_zone_id', 'rewarded_source_id'], 'rewarded_daily_stats_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rewarded_daily_stats');
        Schema::dropIfExists('rewarded_impressions');
        Schema::dropIfExists('rewarded_sources');
        Schema::dropIfExists('rewarded_zones');
    }
};
