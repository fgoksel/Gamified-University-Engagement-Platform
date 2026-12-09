<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Task #179: the features that wait for the professor's answer (P2 to P6) are built, and the system
 * admin turns each one on when the professor says yes. Stored with the other system-wide values; every switch is
 * off until it is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->json('switches')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn('switches');
        });
    }
};
