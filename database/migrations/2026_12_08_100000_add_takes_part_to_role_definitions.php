<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Task #172 ("Accounts, roles and admins", rule 2, P8): each role says whether its holders still take
 * part in the events of the area where they hold it. Every role starts ticked, so nothing changes until
 * an admin unticks one (a student tutor who helps run a course, for example).
 *
 * Going back would forget the roles whose box was unticked and give their holders points again, so it
 * stops while any role has the box unticked: tick them again first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('role_definitions', function (Blueprint $table) {
            $table->boolean('takes_part_in_own_events')->default(true)->after('delegable');
        });
    }

    public function down(): void
    {
        $unticked = DB::table('role_definitions')->where('takes_part_in_own_events', false)->count();

        if ($unticked > 0) {
            throw new RuntimeException("{$unticked} role(s) do not take part in their own events. Tick the box on them again, then roll back.");
        }

        Schema::table('role_definitions', function (Blueprint $table) {
            $table->dropColumn('takes_part_in_own_events');
        });
    }
};
