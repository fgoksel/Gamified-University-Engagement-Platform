<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Task #177: the Semesters page prepares the next semester before it starts, so a semester can also be
 * "upcoming", next to "active" (only one at a time) and "archived" (closed). The column becomes a short
 * string; the values stay the same words.
 *
 * Going back would leave an upcoming semester with a status the old column cannot hold, so it stops
 * while one exists: make it active or delete it first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('semesters', function (Blueprint $table) {
            $table->string('status', 20)->default('active')->change();
        });
    }

    public function down(): void
    {
        $upcoming = DB::table('semesters')->where('status', 'upcoming')->count();

        if ($upcoming > 0) {
            throw new RuntimeException("{$upcoming} semester(s) are still upcoming. Make them active or delete them, then roll back.");
        }

        Schema::table('semesters', function (Blueprint $table) {
            $table->enum('status', ['active', 'archived'])->default('active')->change();
        });
    }
};
