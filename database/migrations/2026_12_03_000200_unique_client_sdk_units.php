<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * A client-SDK ad unit (e.g. an AdMob unit) belongs to one rewarded source.
 * The network reports its earnings per unit in its own reporting day, so they
 * cannot be divided between sources. Any duplicates are kept but disabled and
 * renamed (nothing is deleted) before the unique index is added.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('rewarded_sources')
            ->whereNotNull('client_network')->whereNotNull('client_unit_id')
            ->orderBy('id')->get(['id', 'client_network', 'client_unit_id'])
            ->groupBy(fn ($s) => $s->client_network.'|'.$s->client_unit_id)
            ->flatMap(fn ($group) => $group->slice(1));

        foreach ($duplicates as $source) {
            DB::table('rewarded_sources')->where('id', $source->id)->update([
                'enabled' => false,
                'client_unit_id' => mb_substr($source->client_unit_id.' (duplicate #'.$source->id.')', 0, 255),
            ]);
            Log::warning('Disabled a duplicate client-SDK rewarded source', ['source' => $source->id, 'unit' => $source->client_unit_id]);
        }

        Schema::table('rewarded_sources', function (Blueprint $table) {
            $table->unique(['client_network', 'client_unit_id'], 'rewarded_sources_client_unit_unique');
        });
    }

    public function down(): void
    {
        Schema::table('rewarded_sources', function (Blueprint $table) {
            $table->dropUnique('rewarded_sources_client_unit_unique');
        });
    }
};
