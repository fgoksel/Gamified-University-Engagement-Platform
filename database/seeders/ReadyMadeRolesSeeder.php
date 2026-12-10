<?php

namespace Database\Seeders;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\RoleDefinition;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Task #166: the roles every school starts with, so nobody builds the usual ones by hand. They are
 * ordinary global roles, full by default: the system admin edits or archives them like any other,
 * and whoever wants less for some people makes a lighter copy on the Roles page ("Make a copy").
 *
 * Safe to run again: a role is only added while there is no global role of that name, archived ones
 * included, so a role someone already made, changed or archived keeps what it has.
 */
class ReadyMadeRolesSeeder extends Seeder
{
    public const AREA_ADMIN = 'Area admin';

    public const ORGANISER = 'Organiser';

    public const STUDENT = 'Student';

    public const STUDENT_TUTOR = 'Student tutor';

    /**
     * Name => description, powers and what the holder may pass on.
     *
     * @return array<string, array{description: string, capabilities: list<Capability>, delegable: list<Capability>}>
     */
    public static function roles(): array
    {
        return [
            self::AREA_ADMIN => [
                'description' => 'Runs an area and everything below it: its areas, people, roles, events and leaderboards, and appoints area admins below. On the top area also the category list.',
                'capabilities' => RoleDefinition::areaAdminCapabilities(),
                'delegable' => RoleDefinition::areaAdminCapabilities(),
            ],
            self::ORGANISER => [
                'description' => 'Creates and runs events in the area: publishes them, selects applicants, checks attendance with QR codes, gives the points and makes leaderboards.',
                'capabilities' => [
                    Capability::View,
                    Capability::AccessView,
                    Capability::EventsView,
                    Capability::EventsCreate,
                    Capability::EventsManage,
                    Capability::ApplicationsManage,
                    Capability::PointsCredit,
                    Capability::QrCodesManage,
                    Capability::LeaderboardsManage,
                ],
                'delegable' => [],
            ],
            self::STUDENT => [
                'description' => 'Sees the area and its events, applies to them and earns points there. A general area can give it to every new student.',
                'capabilities' => RoleDefinition::plainStudentCapabilities(),
                'delegable' => [],
            ],
            // Without "Manage events": a tutor's events stay drafts until an organiser publishes them.
            // "Takes part in its own events" stays ticked (Task #172): D04 lets a tutor earn points as a
            // participant, and the professor has not answered P8 yet. An admin unticks it on the role.
            self::STUDENT_TUTOR => [
                'description' => 'Helps run the events of a course: makes drafts that an organiser publishes, selects applicants and checks attendance. Nobody gives points to themselves (D04).',
                'capabilities' => [
                    Capability::View,
                    Capability::EventsView,
                    Capability::EventsCreate,
                    Capability::ApplicationsManage,
                    Capability::PointsCredit,
                    Capability::QrCodesManage,
                ],
                'delegable' => [],
            ],
        ];
    }

    public function run(): void
    {
        // The first system admin, if there is one yet: the roles are the system's, not a person's.
        $madeBy = User::query()
            ->whereHas('roles', fn ($role) => $role->where('name', UserRole::Admin->value))
            ->orderBy('id')
            ->value('id');

        foreach (self::roles() as $name => $role) {
            if (RoleDefinition::query()->whereNull('topic_id')->where('name', $name)->exists()) {
                continue;
            }

            RoleDefinition::create([
                'name' => $name,
                'description' => $role['description'],
                'topic_id' => null,
                'capabilities' => self::values($role['capabilities']),
                'delegable' => self::values($role['delegable']),
                'created_by_id' => $madeBy,
            ]);
        }
    }

    /**
     * @param  list<Capability>  $capabilities
     * @return list<string>
     */
    private static function values(array $capabilities): array
    {
        return Capability::normalise(array_map(fn (Capability $capability) => $capability->value, $capabilities));
    }
}
