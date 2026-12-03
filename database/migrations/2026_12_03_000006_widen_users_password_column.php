<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy column is varchar(60), which only fits bcrypt. Widen it so the
 * hashing driver can be changed (e.g. argon2id) without truncation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password', 255)->change();
        });
    }

    public function down(): void
    {
        // Intentionally not narrowed again: that could truncate hashes.
    }
};
