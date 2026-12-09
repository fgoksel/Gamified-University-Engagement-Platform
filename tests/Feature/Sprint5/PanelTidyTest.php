<?php

namespace Tests\Feature\Sprint5;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\EventModeration;
use App\Filament\Pages\HallScreen;
use App\Filament\Pages\People;
use App\Filament\Pages\PointsReset;
use App\Filament\Pages\Semesters;
use App\Filament\Pages\SystemAdmins;
use App\Filament\Widgets\SystemHealth;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Sprint 5, U29 (#163): the admin panel is tidy. Its menu has three groups (System, Moderation, In the
 * app), a health card shows whether the background parts work, and a temporary password asks for all
 * three password fields at once.
 */
class PanelTidyTest extends TopicTestCase
{
    public function test_the_menu_has_a_system_and_a_moderation_group(): void
    {
        foreach ([People::class, SystemAdmins::class, Semesters::class, HallScreen::class] as $page) {
            $this->assertSame('System', $page::getNavigationGroup(), $page);
        }

        foreach ([EventModeration::class, PointsReset::class] as $page) {
            $this->assertSame('Moderation', $page::getNavigationGroup(), $page);
        }

        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee('System')->assertSee('Moderation')->assertSee('In the app');
    }

    public function test_the_health_card_shows_the_queue_failed_jobs_scheduler_and_mail(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'connection' => 'database', 'queue' => 'default',
            'payload' => '{}', 'exception' => 'Boom', 'failed_at' => now(),
        ]);
        Cache::forget(SystemHealth::HEARTBEAT);

        Livewire::actingAs($this->admin)->test(SystemHealth::class)
            ->assertSee('System health')
            ->assertSee('Something failed in the last three days.')
            ->assertSee('Stopped')
            ->assertSee('It has not run yet.');

        Cache::forever(SystemHealth::HEARTBEAT, now()->subMinute()->toIso8601String());

        Livewire::actingAs($this->admin)->test(SystemHealth::class)->assertSee('Running');
    }

    public function test_the_scheduler_writes_its_heartbeat_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => $event->description === 'scheduler-heartbeat');

        $this->assertCount(1, $events);
        $this->assertSame('* * * * *', $events->first()->expression);

        Cache::forget(SystemHealth::HEARTBEAT);
        $events->first()->run(app());
        $this->assertNotNull(Cache::get(SystemHealth::HEARTBEAT));
    }

    public function test_a_temporary_password_shows_all_three_fields_at_once(): void
    {
        $this->admin->forceFill(['must_change_password' => true])->save();

        Livewire::actingAs($this->admin)->test(EditProfile::class)
            ->assertFormFieldIsVisible('password')
            ->assertFormFieldIsVisible('passwordConfirmation')
            ->assertFormFieldIsVisible('currentPassword');
    }
}
