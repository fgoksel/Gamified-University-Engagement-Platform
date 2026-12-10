<?php

namespace Tests\Feature\Sprint5;

use App\Models\Leaderboard;
use App\Models\PointTransaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U23 (#157): the login page is a front door. Beside what students get, it shows the top
 * three of the first board on the public hall screen, exactly as the hall shows them: Neptun codes,
 * names only where the system admin turned them on (N13).
 */
class LoginTeaserTest extends EventTestCase
{
    private function board(array $data = []): Leaderboard
    {
        return Leaderboard::create([
            'topic_id' => $this->course->id,
            'name' => 'Databases board',
            'visibility' => Leaderboard::PUBLIC,
            'created_by_id' => $this->admin->id,
            ...$data,
        ])->fresh();
    }

    private function credit(User $student, int $points): void
    {
        $event = $this->makeEvent(['points_value' => $points]);

        PointTransaction::create([
            'student_id' => $student->id,
            'event_id' => $event->id,
            'semester_id' => $event->semester_id,
            'credited_by_id' => $this->admin->id,
            'points' => $points,
            'type' => PointTransaction::CREDIT,
            'source' => 'import',
            'category' => 'academic',
        ]);
    }

    private function fourStudents(): void
    {
        foreach (['ANNA01' => 40, 'BELA01' => 30, 'CSAB01' => 20, 'DORA01' => 10] as $neptun => $points) {
            $this->credit($this->student("Student {$neptun}", $neptun), $points);
        }
    }

    public function test_without_a_hall_board_there_is_no_teaser(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->where('teaser', null));
    }

    public function test_the_teaser_shows_the_top_three_by_code_while_names_are_off(): void
    {
        $this->board();
        $this->fourStudents();

        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('teaser.board', 'Databases board')
            ->where('teaser.area', 'Databases')
            ->where('teaser.rows', [
                ['rank' => 1, 'label' => 'ANNA01', 'points' => 40],
                ['rank' => 2, 'label' => 'BELA01', 'points' => 30],
                ['rank' => 3, 'label' => 'CSAB01', 'points' => 20],
            ]));
    }

    public function test_names_show_only_where_the_hall_shows_them(): void
    {
        $this->board(['hall_show_names' => true, 'show_first_name' => true, 'show_last_name' => true]);
        $this->fourStudents();

        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('teaser.rows.0.label', 'Student ANNA01'));
    }

    public function test_a_board_that_is_not_public_is_never_teased(): void
    {
        $this->board(['visibility' => Leaderboard::AREA]);
        $this->fourStudents();

        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->where('teaser', null));
    }
}
