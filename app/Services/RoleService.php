<?php

namespace App\Services;

use App\Enums\Capability;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The only place that writes role definitions.
 *
 * A definition is a name plus registry capabilities. Creating or changing one
 * never touches who holds it; archiving one only stops new assignments.
 * Assignments of a changed role keep working with the role's new powers, so a
 * change to a role that people hold must be acknowledged with the number of
 * affected assignments.
 */
class RoleService
{
    public function __construct(private TopicAccess $access) {}

    /**
     * @param  array{name?: mixed, description?: mixed, capabilities?: mixed, delegable?: mixed}  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function create(User $actor, ?Topic $scope, array $data): RoleDefinition
    {
        $fields = $this->validated($data);

        Gate::forUser($actor)->authorize('create', [RoleDefinition::class, $scope, $fields['capabilities'], $fields['delegable']]);

        return DB::transaction(function () use ($actor, $scope, $fields) {
            $role = RoleDefinition::create([
                ...$fields,
                'topic_id' => $scope?->id,
                'created_by_id' => $actor->id,
            ]);

            TopicAudit::record($actor, 'role.created', $scope?->id, 'role_definition', $role->id, null, $this->snapshot($role));

            return $role;
        });
    }

    /**
     * How many assignments a change would affect.
     *
     * @return array{assignments: int, people: int}
     */
    public function usage(RoleDefinition $role): array
    {
        $active = RoleAssignment::query()->active()->where('role_definition_id', $role->id);

        return [
            'assignments' => (clone $active)->count(),
            'people' => (clone $active)->distinct()->count('user_id'),
        ];
    }

    /**
     * @param  array{name?: mixed, description?: mixed, capabilities?: mixed, delegable?: mixed, acknowledge_affected?: mixed}  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function update(User $actor, RoleDefinition $role, array $data): RoleDefinition
    {
        $fields = $this->validated($data);

        return DB::transaction(function () use ($actor, $role, $data, $fields) {
            $role = RoleDefinition::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();
            $this->access->flush();

            // Unticking "takes part in its own events" changes who earns points, like a power does (Task #172).
            $changesPower = $fields['capabilities'] !== $role->capabilityList() || $fields['delegable'] !== $role->delegableList()
                || $fields['takes_part_in_own_events'] !== $role->takes_part_in_own_events;

            Gate::forUser($actor)->authorize('update', [$role, $fields['capabilities'], $fields['delegable'], $changesPower]);

            if ($changesPower) {
                $usage = $this->usage($role);

                if ($usage['assignments'] > 0 && ! filter_var($data['acknowledge_affected'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    throw ValidationException::withMessages([
                        'capabilities' => __('areas.role_service.confirm_change', ['assignments' => $usage['assignments'], 'people' => $usage['people']]),
                    ]);
                }
            }

            $before = $this->snapshot($role);
            $role->update([...$fields, 'version' => $role->version + 1]);

            TopicAudit::record($actor, 'role.updated', $role->topic_id, 'role_definition', $role->id, $before, $this->snapshot($role));

            return $role;
        });
    }

    /**
     * Stop new assignments of a role (or allow them again). Existing
     * assignments are not ended and nobody loses access.
     *
     * @throws AuthorizationException
     */
    public function setArchived(User $actor, RoleDefinition $role, bool $archived): RoleDefinition
    {
        return DB::transaction(function () use ($actor, $role, $archived) {
            $role = RoleDefinition::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();
            $this->access->flush();

            Gate::forUser($actor)->authorize('update', [$role, $role->capabilityList(), $role->delegableList(), true]);

            if ($role->isArchived() === $archived) {
                return $role;
            }

            $before = $this->snapshot($role);
            $role->update(['archived_at' => $archived ? now() : null, 'version' => $role->version + 1]);

            TopicAudit::record($actor, $archived ? 'role.archived' : 'role.restored', $role->topic_id, 'role_definition', $role->id, $before, $this->snapshot($role));

            return $role;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, description: ?string, capabilities: list<string>, delegable: list<string>}
     *
     * @throws ValidationException
     */
    private function validated(array $data): array
    {
        $clean = Validator::make([
            'name' => is_string($data['name'] ?? null) ? trim($data['name']) : ($data['name'] ?? null),
            'description' => is_string($data['description'] ?? null) ? trim($data['description']) : ($data['description'] ?? null),
            'capabilities' => $data['capabilities'] ?? [],
            'delegable' => $data['delegable'] ?? [],
            // Ticked unless the form says otherwise (Task #172).
            'takes_part_in_own_events' => $data['takes_part_in_own_events'] ?? true,
        ], [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'capabilities' => ['required', 'array', 'min:1'],
            'capabilities.*' => ['string', 'in:'.implode(',', Capability::values())],
            'delegable' => ['array'],
            'delegable.*' => ['string', 'in:'.implode(',', Capability::values())],
            'takes_part_in_own_events' => ['boolean'],
        ], [
            'name.required' => __('areas.role_service.give_the_role_a_name'),
            'capabilities.required' => __('areas.role_service.choose_at_least_one_thing'),
            'capabilities.min' => __('areas.role_service.choose_at_least_one_thing'),
        ])->validate();

        $capabilities = Capability::normalise($clean['capabilities']);
        $delegable = Capability::normalise($clean['delegable'] ?? []);

        foreach ($capabilities as $value) {
            $missing = array_values(array_diff(
                array_map(fn (Capability $c) => $c->value, Capability::from($value)->requires()),
                $capabilities,
            ));
            if ($missing !== []) {
                $names = implode(', ', array_map(fn (string $m) => Capability::from($m)->label(), $missing));
                throw ValidationException::withMessages([
                    'capabilities' => __('areas.role_service.also_needs', ['power' => Capability::from($value)->label(), 'needs' => $names]),
                ]);
            }
        }

        if (array_diff($delegable, $capabilities) !== []) {
            throw ValidationException::withMessages([
                'delegable' => __('areas.role_service.a_role_can_only_pass'),
            ]);
        }

        return [
            'name' => $clean['name'],
            'description' => ($clean['description'] ?? '') === '' ? null : $clean['description'],
            'capabilities' => $capabilities,
            'delegable' => $delegable,
            'takes_part_in_own_events' => filter_var($clean['takes_part_in_own_events'], FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(RoleDefinition $role): array
    {
        return [
            'name' => $role->name,
            'description' => $role->description,
            'topic_id' => $role->topic_id,
            'capabilities' => $role->capabilityList(),
            'delegable' => $role->delegableList(),
            'takes_part_in_own_events' => $role->takes_part_in_own_events,
            'archived' => $role->isArchived(),
        ];
    }
}
