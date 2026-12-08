<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #173 ("Accounts, roles and admins", 11 November): the importer chooses the role, and the Neptun
 * course import moves into the areas. On the Faculty's Access tab, Import a file with a Course Code
 * column gives each row the chosen role in the area below with that code. The admin panel's course
 * enrolment import, Faculties and Faculty courses are gone.
 */
class CourseCodeImportTest extends TopicTestCase
{
    private Topic $faculty;

    private Topic $databases;

    private Topic $web;

    private RoleDefinition $student;

    private User $bela;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $university = $this->topic('University');
        $this->faculty = $this->topic('Faculty of Informatics', $university);
        $this->databases = $this->topic('Databases', $this->faculty, data: ['code' => 'IMDB101']);
        $this->web = $this->topic('Web Development', $this->faculty, data: ['code' => 'IMWEB2']);

        $this->student = $this->role('Student', [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::EarnPoints]);

        $this->bela = $this->makeUser(UserRole::Teacher, 'Béla');
        $this->assign($this->bela, $this->role('Area admin', [
            Capability::View, Capability::AccessView, Capability::InvitePeople, Capability::EventsView, Capability::EventsApply,
        ]), $this->faculty);
    }

    private function student(string $neptun): User
    {
        $user = $this->makeUser(UserRole::Student, "Student {$neptun}");
        $user->forceFill(['neptun_code' => $neptun])->save();

        return $user;
    }

    private function import(string $csv): void
    {
        $this->actingAs($this->bela)->post("/topics/{$this->faculty->id}/imports", [
            'file' => UploadedFile::fake()->createWithContent('neptun-export.csv', $csv),
            'role_definition_id' => $this->student->id,
            'parent_topic_ids' => [],
        ])->assertRedirect();
    }

    /**
     * @return list<string>
     */
    private function placesOf(User $user): array
    {
        return RoleAssignment::query()->active()->where('user_id', $user->id)
            ->join('topics', 'topics.id', '=', 'role_assignments.topic_id')
            ->orderBy('topics.title')->pluck('topics.title')->all();
    }

    private function importResult(): string
    {
        return (string) ($this->bela->notifications()->latest()->first()?->data['body'] ?? '');
    }

    public function test_each_row_goes_to_the_area_below_with_its_course_code(): void
    {
        $anna = $this->student('ANNA01');
        $dora = $this->student('DORA01');

        // The Neptun export's Course Name column is simply not read.
        $this->import("Neptun Code,Course Code,Course Name\nANNA01,IMDB101,Databases\nDORA01,imweb2,Web Development\nDORA01,IMDB101,Databases\n");

        $this->assertSame(['Databases'], $this->placesOf($anna));
        $this->assertSame(['Databases', 'Web Development'], $this->placesOf($dora));
        $this->assertStringContainsString('Databases: 2.', $this->importResult());
        $this->assertStringContainsString('Web Development: 1.', $this->importResult());
    }

    public function test_a_code_no_area_has_or_several_areas_share_is_skipped_and_listed(): void
    {
        $this->topic('Databases lab', $this->databases, data: ['code' => 'LAB1']);
        $this->topic('Web lab', $this->web, data: ['code' => 'LAB1']);
        $anna = $this->student('ANNA01');

        $this->import("Neptun Code,Course Code\nANNA01,NOPE99\nANNA01,LAB1\n");

        $this->assertSame([], $this->placesOf($anna));
        $this->assertStringContainsString('no area below Faculty of Informatics has the course code NOPE99', $this->importResult());
        $this->assertStringContainsString('several areas below Faculty of Informatics have the course code LAB1', $this->importResult());
    }

    public function test_without_a_course_code_the_role_is_given_on_the_area_itself_as_before(): void
    {
        $anna = $this->student('ANNA01');

        $this->import("Neptun Code\nANNA01\n");

        $this->assertSame(['Faculty of Informatics'], $this->placesOf($anna));
    }

    public function test_a_new_person_from_the_export_gets_an_account_in_their_course(): void
    {
        $this->import("Neptun Code,Full Name,Email,Course Code\nNEW001,Nora New,nora@student.pte.hu,IMWEB2\n");

        $nora = User::where('neptun_code', 'NEW001')->firstOrFail();
        $this->assertSame('invited', $nora->status);
        $this->assertSame(['Web Development'], $this->placesOf($nora));
    }

    public function test_the_admin_panels_course_import_faculties_and_faculty_courses_are_gone(): void
    {
        $this->actingAs($this->admin);

        $this->post('/admin/import/enrolments')->assertNotFound();
        $this->get('/admin/faculties')->assertNotFound();
        $this->get('/admin/faculty-courses')->assertNotFound();
    }
}
