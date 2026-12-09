<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\TopicTag;
use App\Models\TopicTagRequest;
use App\Models\User;
use App\Notifications\TopicTagRequestApprovedNotification;
use App\Notifications\TopicTagRequestRejectedNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Task #175 ("Accounts, roles and admins" of 11 November: move Tags and tag requests next to
 * Categories, as one Categories and tags page for the top area admin): tags are added, renamed,
 * retired and brought back, and requests are approved or rejected in the app, by the same people
 * who change the category list. The admin panel's Topic tags and Tag requests pages are gone.
 */
class TagsInTheAppTest extends EventTestCase
{
    private User $rootAdmin;

    private User $organiser;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->rootAdmin = $this->makeUser(UserRole::Teacher, 'Root Admin');
        $this->assign($this->rootAdmin, $this->role('University admin', [Capability::View, Capability::CategoriesManage]), $this->university);
        $this->organiser = $this->staff([Capability::EventsCreate], null, 'Csilla');
    }

    private function request(string $name = 'Robot League'): TopicTagRequest
    {
        return TopicTagRequest::create([
            'proposed_name' => $name,
            'category' => 'scientific',
            'justification' => 'Weekly robot matches.',
            'requested_by_id' => $this->organiser->id,
            'status' => 'pending',
        ]);
    }

    public function test_the_categories_page_lists_the_tags_and_the_waiting_requests(): void
    {
        TopicTag::create(['name' => 'Chess', 'category' => 'sports', 'is_active' => true]);
        TopicTag::create(['name' => 'Old Club', 'category' => 'community', 'is_active' => false]);
        $this->request();

        foreach ([$this->admin, $this->rootAdmin] as $user) {
            $this->actingAs($user)->get('/categories')->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Categories/Index')
                    ->where('tags', fn ($tags) => collect($tags)->pluck('active', 'name')->all() === ['Chess' => true, 'Old Club' => false])
                    ->where('tagRequests.0.name', 'Robot League')
                    ->where('tagRequests.0.by', 'Csilla'));
        }
    }

    public function test_only_the_people_who_change_the_categories_change_the_tags(): void
    {
        $this->actingAs($this->organiser)->get('/categories')->assertRedirect('/');
        $this->actingAs($this->organiser)->post('/categories/tags', ['name' => 'Sneaky', 'category' => 'sports'])->assertRedirect('/');

        $this->assertFalse(TopicTag::where('name', 'Sneaky')->exists());
    }

    public function test_a_tag_is_added_renamed_retired_and_brought_back(): void
    {
        $this->actingAs($this->rootAdmin)->from('/categories')
            ->post('/categories/tags', ['name' => 'Chess', 'category' => 'sports', 'description' => 'Club evenings'])
            ->assertSessionHasNoErrors();
        $tag = TopicTag::where('name', 'Chess')->firstOrFail();
        $this->assertTrue($tag->is_active);

        $this->actingAs($this->rootAdmin)->from('/categories')
            ->post('/categories/tags', ['name' => 'Chess', 'category' => 'sports'])
            ->assertSessionHasErrors(['name' => 'A topic tag with this name already exists.']);

        $this->actingAs($this->rootAdmin)->put("/categories/tags/{$tag->id}", ['name' => 'Chess club', 'category' => 'community'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Chess club', 'community'], [$tag->fresh()->name, $tag->fresh()->category]);

        $this->actingAs($this->rootAdmin)->post("/categories/tags/{$tag->id}/retire");
        $this->assertFalse($tag->fresh()->is_active);
        $this->assertFalse($tag->fresh()->isPickable());

        $this->actingAs($this->rootAdmin)->post("/categories/tags/{$tag->id}/restore");
        $this->assertTrue($tag->fresh()->is_active);
    }

    public function test_approving_a_request_makes_the_tag_and_tells_the_organiser(): void
    {
        $request = $this->request();

        $this->actingAs($this->rootAdmin)->post("/categories/tag-requests/{$request->id}/approve")->assertSessionHasNoErrors();

        $this->assertTrue(TopicTag::where('name', 'Robot League')->where('category', 'scientific')->where('is_active', true)->exists());
        $this->assertSame('approved', $request->fresh()->status);
        Notification::assertSentTo($this->organiser, TopicTagRequestApprovedNotification::class);

        // Decided once.
        $this->actingAs($this->rootAdmin)->post("/categories/tag-requests/{$request->id}/reject")->assertSessionHasErrors('status');
    }

    public function test_approving_a_name_that_is_already_a_tag_is_refused(): void
    {
        TopicTag::create(['name' => 'Robot League', 'category' => 'sports', 'is_active' => true]);
        $request = $this->request();

        $this->actingAs($this->rootAdmin)->post("/categories/tag-requests/{$request->id}/approve")
            ->assertSessionHasErrors('proposed_name');

        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_rejecting_a_request_gives_the_organiser_the_reason(): void
    {
        $request = $this->request();

        $this->actingAs($this->rootAdmin)->post("/categories/tag-requests/{$request->id}/reject", ['reason' => 'Use the Robotics tag'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['rejected', 'Use the Robotics tag'], [$request->fresh()->status, $request->fresh()->rejection_reason]);
        Notification::assertSentTo($this->organiser, TopicTagRequestRejectedNotification::class);
    }

    public function test_the_admin_panels_tag_pages_are_gone(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/topic-tags')->assertNotFound();
        $this->get('/admin/topic-tag-requests')->assertNotFound();
        $this->post('/admin/topic-tag-requests/1/approve')->assertNotFound();
    }
}
