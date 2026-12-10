<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Task #168: there is no observer account any more. Guests watch the hall screen without a login
 * (N12, 9 November), so the "observer" account type is never needed.
 *
 * An account that still holds the type stops the migration instead of being left with no type at
 * all: someone decides what that account becomes, then migrates again. Going back restores the
 * type with the permission it had.
 */
return new class extends Migration
{
    private const ROLE = 'observer';

    private const GUARD = 'web';

    public function up(): void
    {
        $tables = config('permission.table_names');
        $role = DB::table($tables['roles'])->where('name', self::ROLE)->where('guard_name', self::GUARD)->first();

        if ($role === null) {
            return;
        }

        $holders = DB::table($tables['model_has_roles'])->where('role_id', $role->id)->count();

        if ($holders > 0) {
            throw new RuntimeException("{$holders} account(s) still have the observer account type. Give them another type or delete them, then run the migration again.");
        }

        DB::table($tables['role_has_permissions'])->where('role_id', $role->id)->delete();
        DB::table($tables['roles'])->where('id', $role->id)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $tables = config('permission.table_names');

        if (DB::table($tables['roles'])->where('name', self::ROLE)->where('guard_name', self::GUARD)->exists()) {
            return;
        }

        $roleId = DB::table($tables['roles'])->insertGetId([
            'name' => self::ROLE,
            'guard_name' => self::GUARD,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table($tables['permissions'])
            ->where('name', 'leaderboard.view')
            ->where('guard_name', self::GUARD)
            ->value('id');

        if ($permissionId !== null) {
            DB::table($tables['role_has_permissions'])->insert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
