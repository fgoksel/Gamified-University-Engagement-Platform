<?php

namespace App\Services;

use App\Models\Event;
use App\Models\PointTransaction;
use App\Models\RoleAssignment;
use App\Models\Semester;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The university's semesters (Task #177, UC-3.3; "Accounts, roles and admins": semesters apply to
 * everyone, so they stay in the admin panel). One semester is active at a time: new events and roles
 * belong to it. The next one is prepared as upcoming and made active when it starts, which closes the
 * one before. A closed semester keeps its points; its single awards can no longer be taken back
 * (PointLedger::reverse).
 */
class SemesterCalendar
{
    public const UPCOMING = 'upcoming';

    public const ACTIVE = 'active';

    public const CLOSED = 'archived';

    public function active(): ?Semester
    {
        return Semester::query()->where('status', self::ACTIVE)->orderByDesc('starts_at')->first();
    }

    /**
     * A new semester: upcoming, or active at once while there is no active semester (a new installation).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data): Semester
    {
        $fields = $this->validated($data, null);

        return DB::transaction(fn () => Semester::create([
            ...$fields,
            'status' => $this->active() === null ? self::ACTIVE : self::UPCOMING,
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(Semester $semester, array $data): Semester
    {
        if ($semester->status === self::CLOSED) {
            throw ValidationException::withMessages(['name' => __('admin.semesters.closed_cannot_change')]);
        }

        $semester->update($this->validated($data, $semester));

        return $semester;
    }

    /**
     * Start an upcoming semester: the active one closes in the same step, so there is never a moment
     * with two active semesters or none.
     *
     * @throws ValidationException
     */
    public function activate(Semester $semester): Semester
    {
        return DB::transaction(function () use ($semester) {
            $semester = Semester::query()->whereKey($semester->id)->lockForUpdate()->firstOrFail();

            if ($semester->status !== self::UPCOMING) {
                throw ValidationException::withMessages(['semester' => __('admin.semesters.only_upcoming_starts')]);
            }

            Semester::query()->where('status', self::ACTIVE)->lockForUpdate()->update(['status' => self::CLOSED]);
            $semester->update(['status' => self::ACTIVE]);

            return $semester;
        });
    }

    /**
     * Only an upcoming semester that nothing belongs to yet can be deleted.
     *
     * @throws ValidationException
     */
    public function delete(Semester $semester): void
    {
        if ($semester->status !== self::UPCOMING || $this->isUsed($semester)) {
            throw ValidationException::withMessages(['semester' => __('admin.semesters.cannot_delete')]);
        }

        $semester->delete();
    }

    public function isUsed(Semester $semester): bool
    {
        return Event::query()->where('semester_id', $semester->id)->exists()
            || RoleAssignment::query()->where('semester_id', $semester->id)->exists()
            || PointTransaction::query()->where('semester_id', $semester->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, starts_at: string, ends_at: string}
     *
     * @throws ValidationException
     */
    private function validated(array $data, ?Semester $current): array
    {
        $clean = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ], [
            'name.required' => __('admin.semesters.give_a_name'),
            'ends_at.after' => __('admin.semesters.ends_after_start'),
        ])->validate();

        $name = trim($clean['name']);
        $starts = Carbon::parse($clean['starts_at'])->toDateString();
        $ends = Carbon::parse($clean['ends_at'])->toDateString();

        $others = Semester::query()->when($current, fn ($q) => $q->whereKeyNot($current->id));

        if ((clone $others)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => __('admin.semesters.name_taken')]);
        }

        $overlap = (clone $others)->where('starts_at', '<=', $ends)->where('ends_at', '>=', $starts)->first();

        if ($overlap !== null) {
            throw ValidationException::withMessages(['starts_at' => __('admin.semesters.overlaps', ['name' => $overlap->name])]);
        }

        return ['name' => $name, 'starts_at' => $starts, 'ends_at' => $ends];
    }
}
