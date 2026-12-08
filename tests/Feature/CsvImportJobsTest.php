<?php

namespace Tests\Feature;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Jobs\ImportTopicStudentsJob;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Checks the background CSV import (Task #30, Technical Specification 5.6, 7.3.1, 8.1, 8.4) through the
 * importer that is left: Import a file on an area (ImportTopicStudentsJob). The admin panel's organizer
 * and student imports were retired with the People page (Task #174), and the course enrolment import
 * moved into the areas (Task #173).
 */
class CsvImportJobsTest extends TopicTestCase
{
    private Topic $course;

    private RoleDefinition $student;

    private User $importer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();

        $this->course = $this->topic('Databases', $this->topic('University'));
        $this->student = $this->role('Student', [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::EarnPoints]);

        $this->importer = $this->makeUser(UserRole::Teacher, 'Importer');
        $this->assign($this->importer, $this->role('Course admin', [
            Capability::View, Capability::AccessView, Capability::InvitePeople, Capability::EventsView, Capability::EventsApply,
        ]), $this->course);
    }

    private function job(string $path): ImportTopicStudentsJob
    {
        return new ImportTopicStudentsJob($path, $this->importer->id, $this->course->id, $this->student->id);
    }

    private function student(string $neptun): User
    {
        $user = $this->makeUser(UserRole::Student, "Student {$neptun}");
        $user->forceFill(['neptun_code' => $neptun])->save();

        return $user;
    }

    // ---- Queue behaviour ---------------------------------------------------

    public function test_the_job_runs_in_the_background_with_three_tries_and_growing_waits(): void
    {
        Queue::fake();

        ImportTopicStudentsJob::dispatch('imports/a.csv', $this->importer->id, $this->course->id, $this->student->id);

        Queue::assertPushed(ImportTopicStudentsJob::class);

        $job = $this->job('imports/a.csv');
        $this->assertSame(3, $job->tries);
        $this->assertSame([10, 60, 300], $job->backoff());
    }

    public function test_the_queue_worker_can_restore_the_job(): void
    {
        // The worker unserializes each job before running it. Queue::fake() skips that step, so it
        // is checked here directly.
        $job = new ImportTopicStudentsJob('imports/b.csv', $this->importer->id, $this->course->id, $this->student->id, [7]);
        $restored = unserialize(serialize($job));

        $this->assertSame('imports/b.csv', $restored->path);
        $this->assertSame($this->importer->id, $restored->adminId);
        $this->assertSame($this->course->id, $restored->topicId);
        $this->assertSame([7], $restored->parentTopicIds);
    }

    public function test_a_job_that_keeps_failing_tells_the_importer_and_removes_the_file(): void
    {
        $path = $this->csv("Neptun Code\nANNA01\n");

        $this->job($path)->failed(new RuntimeException('database is gone'));

        $this->assertStringContainsString('failed', $this->importerMessage()['title']);
        Storage::disk('local')->assertMissing($path);
    }

    // ---- The file ------------------------------------------------------------

    public function test_semicolon_delimited_files_with_a_byte_order_mark_are_accepted(): void
    {
        $anna = $this->student('ANNA01');

        $this->job($this->csv("\xEF\xBB\xBFNeptun Code;Full Name;Email\nANNA01;;\n"))->handle();

        $this->assertTrue(RoleAssignment::query()->active()->where(['user_id' => $anna->id, 'topic_id' => $this->course->id])->exists());
    }

    public function test_a_file_with_the_wrong_columns_is_refused_before_any_row_is_imported(): void
    {
        $this->student('ANNA01');
        $path = $this->csv("Name,Mail\nAnna Kiss,anna@example.com\n");

        $this->job($path)->handle();

        $this->assertSame(0, RoleAssignment::query()->where('topic_id', $this->course->id)->where('user_id', '!=', $this->importer->id)->count());
        $message = $this->importerMessage();
        $this->assertStringContainsString('failed', $message['title']);
        $this->assertStringContainsString('Incorrect file structure', $message['body']);
        $this->assertStringContainsString('Neptun Code', $message['body']);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_a_thousand_rows_are_imported_in_one_job(): void
    {
        $rows = "Neptun Code,Full Name,Email\n";
        for ($i = 1; $i <= 1000; $i++) {
            $rows .= sprintf("N%05d,Person %d,person%d@example.com\n", $i, $i, $i);
        }

        $this->job($this->csv($rows))->handle();

        $this->assertSame(1000, RoleAssignment::query()->where('topic_id', $this->course->id)->where('user_id', '!=', $this->importer->id)->count());
        $this->assertStringContainsString('1000 student(s) now have the role "Student" in Databases.', $this->importerMessage()['body']);
    }

    // ---- Helpers -----------------------------------------------------------

    private function csv(string $content): string
    {
        $path = 'imports/'.uniqid('', true).'.csv';
        Storage::disk('local')->put($path, $content);

        return $path;
    }

    /**
     * The newest message the importer received.
     *
     * @return array<string, mixed>
     */
    private function importerMessage(): array
    {
        $sent = Notification::sent($this->importer, DatabaseNotification::class);

        $this->assertNotEmpty($sent, 'The importer got no message.');

        return $sent->last()->toDatabase($this->importer)['data'] ?? $sent->last()->toDatabase($this->importer);
    }
}
