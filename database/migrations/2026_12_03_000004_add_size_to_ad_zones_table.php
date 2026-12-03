<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zone dimensions (used e.g. for the Liberty iframe). Existing zones get the
 * previously hard-coded 728x90.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_zones', function (Blueprint $table) {
            $table->unsignedSmallInteger('width')->default(728)->after('platform');
            $table->unsignedSmallInteger('height')->default(90)->after('width');
        });
    }

    public function down(): void
    {
        Schema::table('ad_zones', function (Blueprint $table) {
            $table->dropColumn(['width', 'height']);
        });
    }
};
