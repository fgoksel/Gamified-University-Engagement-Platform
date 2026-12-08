<?php

namespace Tests;

use App\Enums\Capability;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests don't need built assets or a running Vite dev server.
        $this->withoutVite();
    }

    /**
     * Make a person someone who earns points (Task #171), as the student account type did: the
     * "Earns points" role on the top area, or on the area given. By itself it lets them see
     * nothing; each test gives the roles that let them see and apply.
     */
    protected function earnPoints(User $user, ?Topic $at = null): User
    {
        RoleAssignment::create([
            'topic_id' => ($at ?? $this->topAreaForTests())->id,
            'user_id' => $user->id,
            'role_definition_id' => $this->earnsPointsRole()->id,
            'started_at' => now(),
        ]);

        return $user;
    }

    /**
     * Make a person someone who runs events (Task #171), as the teacher account type did: a role
     * with Create events on the top area, or on the area given, and nothing else.
     */
    protected function runEvents(User $user, ?Topic $at = null): User
    {
        $role = RoleDefinition::query()->where('name', 'Runs events')->whereNull('topic_id')->first()
            ?? RoleDefinition::create([
                'name' => 'Runs events',
                'topic_id' => null,
                'capabilities' => [Capability::EventsCreate->value],
                'delegable' => [],
            ]);

        RoleAssignment::create([
            'topic_id' => ($at ?? $this->topAreaForTests())->id,
            'user_id' => $user->id,
            'role_definition_id' => $role->id,
            'started_at' => now(),
        ]);

        return $user;
    }

    protected function earnsPointsRole(): RoleDefinition
    {
        return RoleDefinition::query()->where('name', 'Earns points')->whereNull('topic_id')->first()
            ?? RoleDefinition::create([
                'name' => 'Earns points',
                'topic_id' => null,
                'capabilities' => [Capability::EarnPoints->value],
                'delegable' => [],
            ]);
    }

    /**
     * The top area, made on the spot (with its closure row) in a test that has none yet.
     */
    private function topAreaForTests(): Topic
    {
        $top = Topic::query()->whereNull('parent_id')->orderBy('id')->first();

        if ($top === null) {
            $top = Topic::create(['title' => 'University', 'parent_id' => null, 'depth' => 0]);
            DB::table('topic_closure')->insert(['ancestor_id' => $top->id, 'descendant_id' => $top->id, 'distance' => 0]);
        }

        return $top;
    }
}
