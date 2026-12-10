<?php

namespace Database\Seeders;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\RoleDefinition;
use App\Models\Semester;
use App\Models\Topic;
use App\Models\TopicTag;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\EventApplicationService;
use App\Services\RoleService;
use App\Services\TopicService;
use Illuminate\Database\Seeder;

/**
 * DEMO DATA ONLY (Task #176): the people of the design "Accounts, roles and admins" (11 November),
 * on top of the Sprint 4 presentation data. Not part of DatabaseSeeder: production and fresh
 * installs stay blank.
 *
 *     php artisan db:seed --class=Sprint5DemoSeeder
 *
 * It runs Sprint4DemoSeeder first (which runs Sprint 2 and 3), then adds six people who show that
 * one rule covers every case: what a person sees and earns comes from their roles on areas, not
 * from an account type (Task #171).
 *
 * - A lecturer who organises on one course and earns no points.
 * - A PhD student who is a student on the Doctoral School and an organiser on a course: both menus.
 * - A student tutor who helps run a course's events and takes no part in them (Task #172).
 * - A team captain who runs the team's events and still takes part in them (Task #172).
 * - An office member who runs a faculty's events without being a teacher.
 * - A faculty area admin, appointed by the top area admin, who invites people into the faculty.
 *
 * Roles, areas, assignments and applications go through the real services. Running it again
 * changes nothing. It refuses to run in production. The walkthrough is in the Sprint 5 demo script.
 */
class Sprint5DemoSeeder extends Seeder
{
    public const PASSWORD = Sprint2DemoSeeder::PASSWORD;

    public const DOCTORAL_SCHOOL = 'Doctoral School';

    public const TUTOR_ROLE = 'Student tutor, no points from its course';

    public const CAPTAIN_ROLE = 'Team captain';

    public const OFFICE_ROLE = 'Faculty office';

    public const TUTOR_EVENT = 'SQL practice hour';

    public const TEAM_EVENT = 'Team training';

    /**
     * Demo accounts: key => [name, email, what they show, Neptun code].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: ?string}>
     */
    public const PEOPLE = [
        'peter' => ['Péter Lakatos', 'sprint5.peter@example.test', 'lecturer', null],
        'dora' => ['Dóra Szabó', 'sprint5.dora@example.test', 'PhD student', 'DORA01'],
        'gabor' => ['Gábor Tóth', 'sprint5.gabor@example.test', 'student tutor', 'GABO01'],
        'kata' => ['Kata Molnár', 'sprint5.kata@example.test', 'team captain', 'KATA01'],
        'judit' => ['Judit Varga', 'sprint5.judit@example.test', 'office member', null],
        'laszlo' => ['László Horváth', 'sprint5.laszlo@example.test', 'faculty area admin', null],
    ];

    /** @var array<string, User> */
    private array $people = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('The Sprint 5 demo data is never seeded in production.');

            return;
        }

        // The tree, its people and the ready-made roles. If they exist, nothing changes.
        $this->call(ReadyMadeRolesSeeder::class);
        $this->call(Sprint4DemoSeeder::class);

        if (User::where('email', self::PEOPLE['peter'][1])->exists()) {
            $this->command?->info('The Sprint 5 demo data already exists. Nothing changed.');

            return;
        }

        $admin = User::role(UserRole::Admin)->where('status', 'active')->orderBy('id')->firstOrFail();
        $olga = User::where('email', Sprint4DemoSeeder::PEOPLE['olga'][1])->firstOrFail();

        foreach (self::PEOPLE as $key => [$name, $email, , $neptun]) {
            $this->people[$key] = $this->person($name, $email, $neptun);
        }

        $university = Topic::where('title', Sprint2DemoSeeder::ROOT)->whereNull('parent_id')->firstOrFail();
        $informatics = $this->area('Faculty of Informatics');
        $sport = $this->area('Faculty of Sport');
        $databases = $this->area('Databases');
        $web = $this->area(Sprint4DemoSeeder::WEB);
        $athletics = $this->area('Athletics Club');

        // The top area admin adds the Doctoral School, as any area admin may below their area.
        $doctoral = app(TopicService::class)->create($olga, $university, [
            'title' => self::DOCTORAL_SCHOOL,
            'description' => 'Sprint 5 demo: PhD students, who may also teach a course.',
        ]);

        $organiser = $this->readyMade(ReadyMadeRolesSeeder::ORGANISER);
        $student = $this->readyMade(ReadyMadeRolesSeeder::STUDENT);
        $areaAdmin = $this->readyMade(ReadyMadeRolesSeeder::AREA_ADMIN);
        [$tutor, $captain, $office] = $this->roles($admin);

        $assignments = app(AssignmentService::class);

        // A lecturer: organiser on one course, no student pages and no points.
        $assignments->grant($admin, $databases, $organiser, $this->people['peter']);

        // A PhD student: a student on the Doctoral School and an organiser on a course, one account.
        $assignments->grant($admin, $doctoral, $student, $this->people['dora']);
        $assignments->grant($admin, $web, $organiser, $this->people['dora']);

        // A student tutor: a student on Databases who also helps run its events, so takes no part in them.
        $assignments->grant($admin, $databases, $student, $this->people['gabor']);
        $assignments->grant($admin, $databases, $tutor, $this->people['gabor']);

        // A team captain: a student on the club who runs the team's events and still takes part in them.
        $assignments->grant($admin, $athletics, $student, $this->people['kata']);
        $assignments->grant($admin, $athletics, $captain, $this->people['kata']);

        // An office member: runs the faculty's events without teaching.
        $assignments->grant($admin, $informatics, $office, $this->people['judit']);

        // A faculty area admin, appointed by the top area admin (decision 4 of the design).
        $assignments->grant($olga, $sport, $areaAdmin, $this->people['laszlo']);

        $this->events($databases, $athletics);
        $this->report();
    }

    /**
     * The three roles the design's examples need beyond the ready-made ones, as global roles the
     * system admin defines. Only the "takes part in its own events" box differs between the tutor and
     * the captain (Task #172).
     *
     * @return array{0: RoleDefinition, 1: RoleDefinition, 2: RoleDefinition}
     */
    private function roles(User $admin): array
    {
        $values = fn (array $capabilities) => array_map(fn (Capability $capability) => $capability->value, $capabilities);
        $roles = app(RoleService::class);
        $runsEvents = [
            Capability::View,
            Capability::EventsView,
            Capability::EventsCreate,
            Capability::ApplicationsManage,
            Capability::PointsCredit,
            Capability::QrCodesManage,
        ];

        $tutor = $roles->create($admin, null, [
            'name' => self::TUTOR_ROLE,
            'description' => 'A lighter copy of Student tutor: helps run the course\'s events (drafts an organiser publishes, applicants, attendance) and takes no part in them.',
            'capabilities' => $values($runsEvents),
            'delegable' => [],
            'takes_part_in_own_events' => false,
        ]);

        $captain = $roles->create($admin, null, [
            'name' => self::CAPTAIN_ROLE,
            'description' => 'Runs the team\'s events and still takes part in them. Nobody gives points to themselves.',
            'capabilities' => $values([...$runsEvents, Capability::EventsManage]),
            'delegable' => [],
            'takes_part_in_own_events' => true,
        ]);

        $office = $roles->create($admin, null, [
            'name' => self::OFFICE_ROLE,
            'description' => 'Runs the faculty\'s events for its departments: creates and publishes them, selects applicants, checks attendance and gives the points.',
            'capabilities' => $values([...$runsEvents, Capability::AccessView, Capability::EventsManage]),
            'delegable' => [],
            'takes_part_in_own_events' => false,
        ]);

        return [$tutor, $captain, $office];
    }

    /**
     * The tutor's draft, waiting for an organiser to publish it, and the captain's training, which
     * the captain applies to like any team member.
     */
    private function events(Topic $databases, Topic $athletics): void
    {
        $this->event($this->people['gabor'], $databases, 'Tutoring', [
            'title' => self::TUTOR_EVENT,
            'description' => 'Drafted by the student tutor. An organiser of the course publishes it.',
            'location' => 'Computer Lab 1, Informatics Building',
            'status' => Event::STATUS_DRAFT,
            'published_at' => null,
        ], startsIn: '+3 days');

        $training = $this->event($this->people['kata'], $athletics, 'University Championship', [
            'title' => self::TEAM_EVENT,
            'description' => 'Run by the team captain, who trains with the team and earns points like everyone else.',
            'location' => 'University Sports Hall',
            'capacity' => 20,
            'points_value' => 10,
        ], startsIn: '+2 days');

        app(EventApplicationService::class)->apply($this->people['kata'], $training);
    }

    private function readyMade(string $name): RoleDefinition
    {
        return RoleDefinition::where('name', $name)->whereNull('topic_id')->firstOrFail();
    }

    private function area(string $title): Topic
    {
        $university = Topic::where('title', Sprint2DemoSeeder::ROOT)->whereNull('parent_id')->firstOrFail();

        return Topic::query()->below($university)->where('title', $title)->firstOrFail();
    }

    /**
     * An event starting at $startsIn (relative to now), two hours long; published unless $data says otherwise.
     *
     * @param  array<string, mixed>  $data
     */
    private function event(User $organiser, Topic $topic, string $tag, array $data, string $startsIn): Event
    {
        $tag = TopicTag::where('name', $tag)->firstOrFail();
        $starts = now()->modify($startsIn)->startOfMinute();

        return Event::create([
            'description' => '',
            'topic_tag_id' => $tag->id,
            'category' => $tag->category,
            'created_by_id' => $organiser->id,
            'owning_topic_id' => $topic->id,
            'audience_topic_id' => $topic->id,
            'semester_id' => Semester::where('status', 'active')->orderByDesc('starts_at')->value('id'),
            'capacity' => 10,
            'application_type' => 'fcfs',
            'points_value' => 15,
            'event_starts_at' => $starts,
            'event_ends_at' => $starts->copy()->addHours(2),
            'application_deadline' => $starts->copy()->subHour(),
            'completion_deadline' => $starts->copy()->addDays(14),
            'status' => Event::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
            'is_hidden' => false,
            'qr_enabled' => true,
            ...$data,
        ]);
    }

    private function person(string $name, string $email, ?string $neptun): User
    {
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => self::PASSWORD,
                'status' => 'active',
                'must_change_password' => false,
                'email_verified_at' => now(),
            ],
        );
        $user->forceFill(['neptun_code' => $neptun])->save();

        return $user;
    }

    private function report(): void
    {
        $this->command?->info('Sprint 5 demo data created. New accounts (password "'.self::PASSWORD.'"):');

        foreach (self::PEOPLE as [$name, $email, $shows, $neptun]) {
            $this->command?->line('  '.str_pad($email, 30).mb_str_pad($name, 16).str_pad($shows, 20).($neptun ?? ''));
        }

        $this->command?->line('Doctoral School: Dóra is a student there and an organiser on Web Development.');
        $this->command?->line('Faculty of Sport: László is its area admin, appointed by Olga.');
    }
}
