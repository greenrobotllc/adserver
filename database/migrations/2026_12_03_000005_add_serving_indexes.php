<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Non-unique indexes for the hot serving / reporting lookups.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_zone_mappings', function (Blueprint $table) {
            $table->index('adzone', 'ad_zone_mappings_adzone_index');
            $table->index(['type', 'add_id'], 'ad_zone_mappings_type_add_id_index');
        });

        Schema::table('daily_views', function (Blueprint $table) {
            $table->index(['date', 'ad_id', 'type', 'adzone'], 'daily_views_lookup_index');
        });

        Schema::table('adprovider', function (Blueprint $table) {
            $table->index('type', 'adprovider_type_index');
        });
    }

    public function down(): void
    {
        Schema::table('ad_zone_mappings', function (Blueprint $table) {
            $table->dropIndex('ad_zone_mappings_adzone_index');
            $table->dropIndex('ad_zone_mappings_type_add_id_index');
        });

        Schema::table('daily_views', function (Blueprint $table) {
            $table->dropIndex('daily_views_lookup_index');
        });

        Schema::table('adprovider', function (Blueprint $table) {
            $table->dropIndex('adprovider_type_index');
        });
    }
};
