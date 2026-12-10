<?php

use App\Enums\Capability;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Task #171 ("Earn points" replaces the student account type, P7): every current student account
 * gets the new power through its student role.
 *
 * A role that may apply to events gets Earn points when it is a plain student role (it sees the
 * area and its events and applies to them, nothing more: the ready-made Student role, the roles
 * general areas give) or when everyone who holds it is a student account (a team captain's role,
 * say). A role that teachers or the system admin hold too, like Area admin, does not: running an
 * area does not make someone a student of it.
 *
 * Rollback: the power did not exist before, so taking it off every role loses nothing.
 */
return new class extends Migration
{
    private const EARN = 'points.earn';

    private const PLAIN = ['topic.view', 'events.view', 'events.apply'];

    public function up(): void
    {
        $students = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'student')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->pluck('model_has_roles.model_id')
            ->map(fn ($id) => (int) $id);

        foreach (DB::table('role_definitions')->orderBy('id')->get(['id', 'capabilities']) as $role) {
            $capabilities = json_decode((string) $role->capabilities, true) ?: [];

            if (! in_array('events.apply', $capabilities, true) || in_array(self::EARN, $capabilities, true)) {
                continue;
            }

            $holders = DB::table('role_assignments')
                ->whereNull('ended_at')
                ->where('role_definition_id', $role->id)
                ->distinct()
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id);

            $plain = array_diff($capabilities, self::PLAIN) === [];
            $onlyStudents = $holders->isNotEmpty() && $holders->diff($students)->isEmpty();

            if ($plain || $onlyStudents) {
                DB::table('role_definitions')->where('id', $role->id)->update([
                    'capabilities' => json_encode(Capability::normalise([...$capabilities, self::EARN])),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('role_definitions')->orderBy('id')->get(['id', 'capabilities', 'delegable']) as $role) {
            $without = fn (?string $list) => json_encode(array_values(array_diff(json_decode((string) $list, true) ?: [], [self::EARN])));

            DB::table('role_definitions')->where('id', $role->id)->update([
                'capabilities' => $without($role->capabilities),
                'delegable' => $without($role->delegable),
            ]);
        }
    }
};
