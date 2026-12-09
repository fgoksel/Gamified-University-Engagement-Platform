<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Filament\Pages\EventModeration;
use App\Filament\Pages\People;
use App\Filament\Pages\Semesters;
use App\Filament\Widgets\SystemOverview;
use App\Models\Semester;
use App\Models\User;
use App\Notifications\AccountInvitationNotification;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #174 ("Accounts, roles and admins", 11 November): one People page in the admin panel, every
 * account with its status, what it does and its roles in areas. Deactivate, bring back, resend the
 * invitation and correct the details; no inviting, which happens on an area's Access tab. Organizers,
 * Students and Subject areas are gone.
 */
class PeoplePageTest extends TopicTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function person(string $name, string $status = 'active', bool $setUp = true): User
    {
        $user = $this->makeUser($name, $status);
        $user->forceFill([
            'email_verified_at' => $setUp ? now() : null,
            'must_change_password' => ! $setUp,
        ])->save();

        return $user;
    }

    public function test_every_account_is_listed_with_what_it_does_and_its_roles_in_areas(): void
    {
        $databases = $this->topic('Databases', $this->topic('University'));
        $dora = $this->person('Dóra');
        $csilla = $this->person('Csilla');
        $this->assign($dora, $this->role('Student', [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::EarnPoints]), $databases);
        // What people do comes from their roles (Task #171).
        $this->assign($csilla, $this->role('Organiser', [Capability::View, Capability::EventsView, Capability::EventsCreate]), $databases);
        $nobody = $this->person('Nobody');

        Livewire::actingAs($this->admin)->test(People::class)
            ->assertCanSeeTableRecords([$dora, $csilla, $nobody, $this->admin])
            ->assertTableColumnStateSet('does', ['Earns points'], $dora)
            ->assertTableColumnStateSet('does', ['Organises'], $csilla)
            ->assertTableColumnStateSet('does', ['System admin'], $this->admin)
            ->assertTableColumnStateSet('areas', 'Student in Databases', $dora)
            ->assertTableColumnStateSet('areas', 'Organiser in Databases', $csilla)
            ->assertTableColumnStateSet('areas', 'No role yet', $nobody);
    }

    public function test_the_list_filters_by_status_and_by_what_people_do(): void
    {
        $dora = $this->person('Dóra');
        $ida = $this->person('Ida', 'invited', setUp: false);
        $csilla = $this->runEvents($this->person('Csilla'));

        Livewire::actingAs($this->admin)->test(People::class)
            ->filterTable('status', 'invited')
            ->assertCanSeeTableRecords([$ida])
            ->assertCanNotSeeTableRecords([$dora, $csilla])
            ->resetTableFilters()
            ->filterTable('does', 'organises')
            ->assertCanSeeTableRecords([$csilla])
            ->assertCanNotSeeTableRecords([$dora, $ida, $this->admin]);
    }

    public function test_the_dashboard_figures_open_the_pages_they_count(): void
    {
        // Roles PDF step 7, "connect the dashboard": each figure is a link.
        Semester::query()->create([
            'name' => '2026/2027 Fall Semester',
            'starts_at' => today()->subMonth(),
            'ends_at' => today()->addMonth(),
            'status' => 'active',
        ]);
        $this->actingAs($this->admin);

        /** @var array<Stat> $stats */
        $stats = (new ReflectionMethod(SystemOverview::class, 'getStats'))->invoke(app(SystemOverview::class));
        $urls = array_map(fn (Stat $stat): ?string => $stat->getUrl(), $stats);

        $this->assertSame([
            People::getUrl(['tableFilters' => ['does' => ['value' => 'organises']]]),
            People::getUrl(['tableFilters' => ['does' => ['value' => 'earns_points']]]),
            Semesters::getUrl(),
            EventModeration::getUrl(),
        ], $urls);
    }

    public function test_the_people_page_takes_its_filter_from_the_address(): void
    {
        $dora = $this->earnPoints($this->person('Dóra'));
        $csilla = $this->runEvents($this->person('Csilla'));

        Livewire::withQueryParams(['tableFilters' => ['does' => ['value' => 'organises']]])
            ->actingAs($this->admin)
            ->test(People::class)
            ->assertCanSeeTableRecords([$csilla])
            ->assertCanNotSeeTableRecords([$dora, $this->admin]);

        Livewire::withQueryParams(['tableFilters' => ['does' => ['value' => 'earns_points']]])
            ->actingAs($this->admin)
            ->test(People::class)
            ->assertCanSeeTableRecords([$dora])
            ->assertCanNotSeeTableRecords([$csilla, $this->admin]);
    }

    public function test_an_invitation_is_sent_again_with_the_right_email_for_the_account(): void
    {
        $ida = $this->person('Ida', 'invited', setUp: false);
        $otto = $this->person('Otto', 'invited', setUp: false);

        Livewire::actingAs($this->admin)->test(People::class)
            ->assertTableActionHidden('resendInvitation', $this->admin)
            ->callTableAction('resendInvitation', $ida)
            ->callTableAction('resendInvitation', $otto);

        Notification::assertSentTo($ida, AccountInvitationNotification::class);
        Notification::assertSentTo($otto, AccountInvitationNotification::class);
    }

    public function test_deactivating_keeps_the_rules_for_your_own_account_and_the_last_system_admin(): void
    {
        $dora = $this->person('Dóra');

        Livewire::actingAs($this->admin)->test(People::class)
            ->assertTableActionDisabled('deactivate', $this->admin)
            ->callTableAction('deactivate', $dora);

        $this->assertSame('inactive', $dora->fresh()->status);
        $this->assertSame('active', $this->admin->fresh()->status);
    }

    public function test_bringing_back_an_account_that_was_never_set_up_invites_it_again(): void
    {
        $never = $this->person('Never', 'inactive', setUp: false);
        $used = $this->person('Used', 'inactive');

        Livewire::actingAs($this->admin)->test(People::class)
            ->callTableAction('activate', $never)
            ->callTableAction('activate', $used);

        $this->assertSame('invited', $never->fresh()->status);
        Notification::assertSentTo($never, AccountInvitationNotification::class);
        $this->assertSame('active', $used->fresh()->status);
        Notification::assertNothingSentTo($used);
    }

    public function test_the_details_can_be_corrected(): void
    {
        $dora = $this->person('Dora');

        Livewire::actingAs($this->admin)->test(People::class)
            ->callTableAction('edit', $dora, ['name' => 'Dóra Kiss', 'email' => 'Dora.Kiss@Student.pte.hu', 'neptun_code' => 'dora01'])
            ->assertHasNoTableActionErrors();

        $dora->refresh();
        $this->assertSame(['Dóra Kiss', 'dora.kiss@student.pte.hu', 'DORA01'], [$dora->name, $dora->email, $dora->neptun_code]);
    }

    public function test_inviting_happens_in_the_app_and_the_old_pages_are_gone(): void
    {
        Livewire::actingAs($this->admin)->test(People::class)
            ->assertActionExists('inviteInTheApp')
            ->assertActionHasUrl('inviteInTheApp', '/topics')
            ->assertActionDoesNotExist('invite')
            ->assertActionDoesNotExist('import');

        $this->actingAs($this->admin);
        $this->get('/admin/people')->assertOk();

        foreach (['/admin/organizers', '/admin/students', '/admin/subject-areas'] as $gone) {
            $this->get($gone)->assertNotFound();
        }

        $this->post('/admin/import/students')->assertNotFound();
    }
}
