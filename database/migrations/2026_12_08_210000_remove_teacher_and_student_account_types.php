<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Task #171, last step ("Earn points" replaces the student account type, P7): the teacher and
 * student account types go. Only the system admin flag stays an account-wide role; everyone else
 * is described by their roles on areas.
 *
 * It refuses while an active or invited student account that is somewhere already (it has points,
 * or a role on an area) holds no role with Earn points: such a person would stop being a student
 * without anyone deciding so, and their points would leave the leaderboards. Give them the Student
 * role on their area first. Nothing changes when it refuses. A student account that is nowhere yet
 * (no role, no points, like a person waiting for an import) loses nothing and does not stop it.
 *
 * Rollback: the account types come back from the powers. Someone who holds Earn points becomes a
 * student account; someone who runs events and does not earn points a teacher account (the old
 * model had one type per person, so someone who does both gets the student one).
 */
return new class extends Migration
{
    /** The account-wide permissions of the two types (RolePermissionSeeder before #171). */
    private const PERMISSIONS = [
        'teacher' => ['leaderboard.view', 'events.view', 'events.manage_own', 'applications.manage', 'points.credit', 'qr_codes.manage', 'topic_tags.request'],
        'student' => ['leaderboard.view', 'events.view', 'events.apply', 'qr_codes.redeem'],
    ];

    /** The powers that run events (RoleDefinition::organiserCapabilities()). */
    private const RUNS_EVENTS = ['events.create', 'events.manage', 'applications.manage', 'points.credit', 'qr_codes.manage'];

    public function up(): void
    {
        $types = DB::table('roles')->whereIn('name', ['teacher', 'student'])->pluck('id', 'name');

        if ($types->isEmpty()) {
            return;
        }

        if (isset($types['student'])) {
            $earners = $this->holders(fn (array $capabilities) => in_array('points.earn', $capabilities, true));
            $missing = DB::table('model_has_roles')
                ->join('users', 'users.id', '=', 'model_has_roles.model_id')
                ->where('model_has_roles.role_id', $types['student'])
                ->where('model_has_roles.model_type', (new User)->getMorphClass())
                ->whereIn('users.status', ['active', 'invited'])
                ->whereNotIn('users.id', $earners->all())
                ->where(fn ($somewhere) => $somewhere
                    ->whereExists(fn ($points) => $points->from('point_transactions')->whereColumn('point_transactions.student_id', 'users.id'))
                    ->orWhereExists(fn ($roles) => $roles->from('role_assignments')->whereColumn('role_assignments.user_id', 'users.id')->whereNull('role_assignments.ended_at')))
                ->orderBy('users.email')
                ->pluck('users.email');

            if ($missing->isNotEmpty()) {
                throw new RuntimeException(sprintf(
                    'Task #171: %d student account(s) hold no role with Earn points yet (%s). Give them the Student role on their area first; nothing was changed.',
                    $missing->count(),
                    $missing->take(10)->implode(', ').($missing->count() > 10 ? ', ...' : ''),
                ));
            }
        }

        DB::transaction(function () use ($types) {
            DB::table('model_has_roles')->whereIn('role_id', $types->values())->delete();
            DB::table('role_has_permissions')->whereIn('role_id', $types->values())->delete();
            DB::table('roles')->whereIn('id', $types->values())->delete();

            // The permissions only these types had: nobody holds them any more.
            DB::table('permissions')
                ->whereNotIn('id', DB::table('role_has_permissions')->select('permission_id'))
                ->whereNotIn('id', DB::table('model_has_permissions')->select('permission_id'))
                ->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $admins = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'admin')
            ->pluck('model_has_roles.model_id');

        $earners = $this->holders(fn (array $capabilities) => in_array('points.earn', $capabilities, true));
        $organisers = $this->holders(fn (array $capabilities) => array_intersect(self::RUNS_EVENTS, $capabilities) !== [])
            ->diff($earners);

        DB::transaction(function () use ($admins, $earners, $organisers) {
            foreach (self::PERMISSIONS as $type => $permissions) {
                $roleId = DB::table('roles')->where(['name' => $type, 'guard_name' => 'web'])->value('id')
                    ?? DB::table('roles')->insertGetId(['name' => $type, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

                foreach ($permissions as $permission) {
                    $permissionId = DB::table('permissions')->where(['name' => $permission, 'guard_name' => 'web'])->value('id')
                        ?? DB::table('permissions')->insertGetId(['name' => $permission, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }

                $people = ($type === 'student' ? $earners : $organisers)->diff($admins);

                foreach ($people->chunk(500) as $chunk) {
                    DB::table('model_has_roles')->insertOrIgnore($chunk->map(fn (int $id) => [
                        'role_id' => $roleId,
                        'model_type' => (new User)->getMorphClass(),
                        'model_id' => $id,
                    ])->values()->all());
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * The people with a role that has not ended whose powers pass the check.
     *
     * @param  callable(list<string>): bool  $check
     * @return Collection<int, int>
     */
    private function holders(callable $check): Collection
    {
        $roles = DB::table('role_definitions')->get(['id', 'capabilities'])
            ->filter(fn ($role) => $check(json_decode((string) $role->capabilities, true) ?: []))
            ->pluck('id');

        return DB::table('role_assignments')
            ->whereNull('ended_at')
            ->whereIn('role_definition_id', $roles->all())
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }
};
