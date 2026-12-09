<?php

namespace App\Models;

use App\Enums\Capability;
use App\Services\TopicAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reusable role: a name and a list of registry capabilities. Global
 * (topic_id null, System Admin only) or limited to one topic and below.
 * The name never decides anything; only "capabilities" and "delegable" do.
 */
class RoleDefinition extends Model
{
    protected static function booted(): void
    {
        // Access answers depend on these rows: never serve a remembered answer after a change.
        static::saved(fn () => app(TopicAccess::class)->flush());
        static::deleted(fn () => app(TopicAccess::class)->flush());
    }

    protected $fillable = [
        'name',
        'description',
        'topic_id',
        'capabilities',
        'delegable',
        'takes_part_in_own_events',
        'created_by_id',
        'archived_at',
        'legacy_key',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'delegable' => 'array',
            'takes_part_in_own_events' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * The powers that make someone help run events: an organiser's work (Task #172).
     *
     * @return list<Capability>
     */
    public static function organiserCapabilities(): array
    {
        return [Capability::EventsCreate, Capability::EventsManage, Capability::ApplicationsManage, Capability::PointsCredit, Capability::QrCodesManage];
    }

    /**
     * The role helps run the events of its area and its holders do not take part in them (Task #172,
     * rule 2 of 11 November): no points from those events, and no applying to them.
     */
    public function keepsHoldersOutOfItsEvents(): bool
    {
        if ($this->takes_part_in_own_events ?? true) {
            return false;
        }

        foreach (self::organiserCapabilities() as $capability) {
            if ($this->has($capability)) {
                return true;
            }
        }

        return false;
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /**
     * @param  Builder<RoleDefinition>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * The powers a plain student role may have (Task #133): see the area and its events, and apply
     * to events. What "Event student" has; a general area may give nothing more.
     *
     * @return list<Capability>
     */
    public static function plainStudentCapabilities(): array
    {
        return [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::EarnPoints];
    }

    /**
     * Everything an area admin does in their area (the ready-made Area admin role, Task #166),
     * except earning points there (Task #171): running an area does not make someone a student of
     * it. They still pass Earn points on with the Student role (TopicAccess::delegable).
     *
     * @return list<Capability>
     */
    public static function areaAdminCapabilities(): array
    {
        return array_values(array_filter(Capability::cases(), fn (Capability $capability) => $capability !== Capability::EarnPoints));
    }

    /**
     * A plain student role: it has at least one capability, and every one of them is a plain student
     * power. The only kind of role a general area gives (Task #133).
     */
    public function isPlainStudentRole(): bool
    {
        $allowed = array_map(fn (Capability $capability) => $capability->value, self::plainStudentCapabilities());
        $has = $this->capabilityList();

        return $has !== [] && array_diff($has, $allowed) === [];
    }

    /**
     * The plain student roles (isPlainStudentRole()). Capabilities are stored as a list, so the
     * check runs on the (short) list of roles, not in SQL.
     *
     * @param  Builder<RoleDefinition>  $query
     */
    public function scopePlainStudent(Builder $query): void
    {
        $query->whereKey(
            static::query()->get(['id', 'capabilities'])
                ->filter(fn (RoleDefinition $role) => $role->isPlainStudentRole())
                ->modelKeys()
        );
    }

    /**
     * The roles with Earn points (Task #171), checked on the short list of roles like plainStudent().
     *
     * @param  Builder<RoleDefinition>  $query
     */
    public function scopeEarningPoints(Builder $query): void
    {
        $query->whereKey(
            static::query()->get(['id', 'capabilities'])
                ->filter(fn (RoleDefinition $role) => $role->has(Capability::EarnPoints))
                ->modelKeys()
        );
    }

    /**
     * The roles that run events (organiserCapabilities(), Task #171), checked on the short list of
     * roles like plainStudent().
     *
     * @param  Builder<RoleDefinition>  $query
     */
    public function scopeOrganising(Builder $query): void
    {
        $query->whereKey(
            static::query()->get(['id', 'capabilities'])
                ->filter(fn (RoleDefinition $role) => collect(self::organiserCapabilities())->contains(fn (Capability $capability) => $role->has($capability)))
                ->modelKeys()
        );
    }

    public function isGlobal(): bool
    {
        return $this->topic_id === null;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function has(Capability $capability): bool
    {
        return in_array($capability->value, $this->capabilities ?? [], true);
    }

    /**
     * @return list<string>
     */
    public function capabilityList(): array
    {
        return Capability::normalise($this->capabilities ?? []);
    }

    /**
     * @return list<string>
     */
    public function delegableList(): array
    {
        return Capability::normalise($this->delegable ?? []);
    }
}
