<?php

namespace Tests\Feature\Sprint5;

use App\Models\Leaderboard;
use App\Models\User;
use App\Services\LeaderboardStandings;
use App\Services\PointCalculationService;
use App\Services\Powers;
use App\Services\StudentHome;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Sprint4DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The safety net of Task #171 ("Earn points" replaces the student and teacher account types, P7).
 *
 * On the Sprint 4 demo data it records who earns points, everyone's points, every leaderboard's
 * ranking and the points on each student's Home, and compares them with the numbers written
 * before #171 changed anything (tests/Fixtures/sprint4-standings.json). Whatever #171 changes,
 * the same people must earn the same points in the same places.
 *
 * To write the fixture again on purpose: WRITE_STANDINGS_FIXTURE=1 php artisan test --filter=StandingsStayTheSameTest
 */
class StandingsStayTheSameTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__.'/../../Fixtures/sprint4-standings.json';

    public function test_the_same_people_earn_the_same_points_in_the_same_places(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(Sprint4DemoSeeder::class);

        $now = $this->standings();

        if (getenv('WRITE_STANDINGS_FIXTURE')) {
            @mkdir(dirname(self::FIXTURE), 0777, true);
            file_put_contents(self::FIXTURE, json_encode($now, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $this->markTestIncomplete('The standings fixture was written; run the test again without WRITE_STANDINGS_FIXTURE.');
        }

        $this->assertFileExists(self::FIXTURE);
        $this->assertSame(json_decode((string) file_get_contents(self::FIXTURE), true), json_decode((string) json_encode($now), true));
    }

    /**
     * The way an existing database takes #171: the demo data as it was before (both rollbacks give
     * the account types back and take Earn points off the roles), then the two migrations forward.
     * The same numbers must come out as written before #171.
     */
    public function test_the_migrations_keep_the_standings_of_a_database_from_before(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(Sprint4DemoSeeder::class);

        $earnPoints = include database_path('migrations/2026_12_08_200000_add_earn_points_to_student_roles.php');
        $accountTypes = include database_path('migrations/2026_12_08_210000_remove_teacher_and_student_account_types.php');

        $accountTypes->down();
        $earnPoints->down();
        $this->assertSame(0, User::query()->earningPoints()->count(), 'Before #171 nobody holds Earn points.');

        $earnPoints->up();
        $accountTypes->up();
        app()->forgetScopedInstances();

        $this->assertSame(json_decode((string) file_get_contents(self::FIXTURE), true), json_decode((string) json_encode($this->standings()), true));
    }

    /**
     * @return array<string, mixed>
     */
    private function standings(): array
    {
        $powers = app(Powers::class);
        $points = app(PointCalculationService::class);
        $earners = User::query()->orderBy('email')->get()->filter(fn (User $user) => $powers->earnsPoints($user))->values();

        return [
            'earners' => $earners->pluck('email')->all(),
            'totals' => $earners->mapWithKeys(fn (User $user) => [$user->email => $points->studentTotals($user->id)])->all(),
            'boards' => Leaderboard::query()->orderBy('name')->get()->mapWithKeys(fn (Leaderboard $board) => [
                $board->name => app(LeaderboardStandings::class)->ranked($board)
                    ->map(fn (object $row) => [User::query()->find($row->student_id)?->email, (int) $row->points, (int) $row->rank])
                    ->all(),
            ])->all(),
            'home' => $earners->mapWithKeys(fn (User $user) => [$user->email => app(StudentHome::class)->for($user)['points']])->all(),
        ];
    }
}
