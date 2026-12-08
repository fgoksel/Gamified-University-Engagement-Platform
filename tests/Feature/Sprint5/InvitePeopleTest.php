<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\AddedToAreaNotification;
use App\Notifications\StudentInvitationNotification;
use App\Services\NotificationFeed;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #176, "Accounts, roles and admins" (11 November): the power is called Invite people, and
 * someone who already has an account and is given a role on an area is told so ("You've been added
 * to Databases as Student"). A new person gets only the setup e-mail; a whole file sends no e-mails.
 */
class InvitePeopleTest extends TopicTestCase
{
    private Topic $faculty;

    private Topic $course;

    private RoleDefinition $student;

    private User $areaAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();

        $university = $this->topic('University');
        $this->faculty = $this->topic('Faculty of Informatics', $university);
        $this->course = $this->topic('Databases', $this->faculty);

        $this->student = $this->role('Student', [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::EarnPoints]);

        $this->areaAdmin = $this->makeUser(UserRole::Teacher, 'Béla');
        $this->assign($this->areaAdmin, $this->role('Faculty admin', [
            Capability::View, Capability::AccessView, Capability::AccessAssign, Capability::InvitePeople,
            Capability::EventsView, Capability::EventsApply,
        ]), $this->faculty);
    }

    private function existingStudent(string $name = 'Dóra', string $neptun = 'DORA01', string $status = 'active'): User
    {
        $user = $this->makeUser(UserRole::Student, $name, $status);
        $user->forceFill(['neptun_code' => $neptun, 'email' => strtolower($neptun).'@student.pte.hu'])->save();

        return $user;
    }

    public function test_the_power_is_called_invite_people_and_keeps_its_stored_value(): void
    {
        $this->assertSame('access.import', Capability::InvitePeople->value);
        $this->assertSame('Invite and import people', Capability::InvitePeople->label());
    }

    public function test_giving_a_role_to_someone_with_an_account_tells_them_by_mail_and_in_the_app(): void
    {
        $dora = $this->existingStudent();

        $this->actingAs($this->areaAdmin)
            ->post("/topics/{$this->course->id}/assignments", ['user_id' => $dora->id, 'role_definition_id' => $this->student->id])
            ->assertRedirect();

        Notification::assertSentTo($dora, AddedToAreaNotification::class, function (AddedToAreaNotification $sent, array $channels) {
            return $sent->topicTitle === 'Databases' && $sent->roleName === 'Student'
                && $sent->actorName === 'Béla' && $channels === ['mail', 'database'];
        });
    }

    public function test_inviting_someone_who_already_has_an_account_tells_them_once(): void
    {
        $dora = $this->existingStudent();

        $this->actingAs($this->areaAdmin)->post("/topics/{$this->course->id}/invitations", [
            'name' => 'Dóra', 'email' => $dora->email, 'account_type' => 'student', 'neptun_code' => 'DORA01',
            'role_definition_id' => $this->student->id, 'parent_topic_ids' => [$this->faculty->id],
        ])->assertRedirect();

        // Two areas, one message.
        Notification::assertSentToTimes($dora, AddedToAreaNotification::class, 1);
        Notification::assertNotSentTo($dora, StudentInvitationNotification::class);
    }

    public function test_a_new_person_gets_only_the_setup_email(): void
    {
        $this->actingAs($this->areaAdmin)->post("/topics/{$this->course->id}/invitations", [
            'name' => 'Nora New', 'email' => 'nora@student.pte.hu', 'account_type' => 'student', 'neptun_code' => 'NORA01',
            'role_definition_id' => $this->student->id, 'parent_topic_ids' => [],
        ])->assertRedirect();

        $nora = User::where('email', 'nora@student.pte.hu')->firstOrFail();
        Notification::assertSentTo($nora, StudentInvitationNotification::class);
        Notification::assertNotSentTo($nora, AddedToAreaNotification::class);
    }

    public function test_a_file_tells_the_people_who_had_accounts_in_the_app_only_and_the_new_ones_nothing_more(): void
    {
        $dora = $this->existingStudent();
        $invited = $this->existingStudent('Ida', 'IDA001', 'invited');

        $file = UploadedFile::fake()->createWithContent('students.csv',
            "Neptun Code,Full Name,Email\nDORA01,,\nIDA001,,\nNEW001,New Person,new@student.pte.hu\n");

        $this->actingAs($this->areaAdmin)->post("/topics/{$this->course->id}/imports", [
            'file' => $file, 'role_definition_id' => $this->student->id, 'parent_topic_ids' => [],
        ])->assertRedirect();

        Notification::assertSentTo($dora, AddedToAreaNotification::class, fn ($sent, array $channels) => $channels === ['database']);
        Notification::assertNotSentTo($invited, AddedToAreaNotification::class);
        Notification::assertNotSentTo(User::where('neptun_code', 'NEW001')->firstOrFail(), AddedToAreaNotification::class);
    }

    public function test_the_notifications_page_names_the_area_and_the_role(): void
    {
        $dora = $this->existingStudent();
        $notification = new DatabaseNotification([
            'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'type' => AddedToAreaNotification::class,
            'data' => ['topic_id' => $this->course->id, 'topic_title' => 'Databases', 'role' => 'Student'],
        ]);
        $notification->created_at = now();
        $notification->setRelation('notifiable', $dora);

        $shown = app(NotificationFeed::class)->present($notification);

        $this->assertSame("You've been added to Databases as Student", $shown['title']);
        $this->assertSame('/', $shown['link']);
    }
}
