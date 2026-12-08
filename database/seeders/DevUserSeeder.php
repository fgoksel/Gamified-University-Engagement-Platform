<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use App\Services\TopicService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Test accounts for trying out login on your own computer (Tasks #14 and #15).
 *
 * Not part of DatabaseSeeder. Run it by hand after the normal seeders:
 *     php artisan db:seed --class=DevUserSeeder
 *
 * Both accounts use the temporary password "password" and must change it at first login, like
 * real users who got a temporary password (UC-2.1 A). Since Task #171 there are no account types:
 * the test teacher holds the ready-made Organiser role and the test student the Student role, on
 * the top area (made as "Test University" when there is none).
 */
class DevUserSeeder extends Seeder
{
    public const PASSWORD = 'password';

    /**
     * Email => [name, ready-made role, Neptun code].
     *
     * @var array<string, array{0: string, 1: string, 2: ?string}>
     */
    public const USERS = [
        'teacher@campusengage.test' => ['Test Teacher', ReadyMadeRolesSeeder::ORGANISER, null],
        'student@campusengage.test' => ['Test Student', ReadyMadeRolesSeeder::STUDENT, 'TEST01'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DevUserSeeder must never run in production.');
        }

        $this->call(ReadyMadeRolesSeeder::class);

        $admin = User::role(UserRole::Admin)->orderBy('id')->first();
        $top = Topic::query()->whereNull('parent_id')->orderBy('id')->first() ?? $this->topArea($admin);

        foreach (self::USERS as $email => [$name, $roleName, $neptun]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => self::PASSWORD,
                    'status' => 'active',
                    'must_change_password' => true,
                    'email_verified_at' => now(),
                    'neptun_code' => $neptun,
                ],
            );

            $role = RoleDefinition::query()->whereNull('topic_id')->where('name', $roleName)->firstOrFail();

            RoleAssignment::query()->active()->firstOrCreate(
                ['topic_id' => $top->id, 'user_id' => $user->id, 'role_definition_id' => $role->id],
                ['granted_by_id' => $admin?->id, 'started_at' => now()],
            );
        }
    }

    /**
     * A top area for the test accounts: made by the system admin when there is one, or directly
     * (with its closure row) on a database seeded only with these accounts.
     */
    private function topArea(?User $admin): Topic
    {
        if ($admin !== null) {
            return app(TopicService::class)->create($admin, null, ['title' => 'Test University']);
        }

        $top = Topic::create(['title' => 'Test University', 'parent_id' => null, 'depth' => 0]);
        DB::table('topic_closure')->insert(['ancestor_id' => $top->id, 'descendant_id' => $top->id, 'distance' => 0]);

        return $top;
    }
}
