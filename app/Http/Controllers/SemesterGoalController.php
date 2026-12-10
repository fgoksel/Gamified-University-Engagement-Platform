<?php

namespace App\Http\Controllers;

use App\Services\Powers;
use App\Services\SemesterCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A student's own points goal for the active semester (Sprint 5, U26): optional, private, changed or
 * dropped at any time. Home draws it as a ring.
 */
class SemesterGoalController extends Controller
{
    public const MAX = 1000;

    public function store(Request $request, Powers $powers, SemesterCalendar $semesters): RedirectResponse
    {
        abort_unless($powers->earnsPoints($request->user()), 403);
        $semester = $semesters->active();
        abort_if($semester === null, 404);

        $data = $request->validate(['points' => ['required', 'integer', 'min:1', 'max:'.self::MAX]], [
            'points.*' => __('home.goal.points_between', ['max' => self::MAX]),
        ]);

        DB::table('semester_goals')->updateOrInsert(
            ['user_id' => $request->user()->id, 'semester_id' => $semester->id],
            ['points' => (int) $data['points'], 'updated_at' => now(), 'created_at' => now()],
        );

        return back()->with('success', __('home.goal.saved', ['points' => (int) $data['points']]));
    }

    public function destroy(Request $request, SemesterCalendar $semesters): RedirectResponse
    {
        $semester = $semesters->active();

        if ($semester !== null) {
            DB::table('semester_goals')->where(['user_id' => $request->user()->id, 'semester_id' => $semester->id])->delete();
        }

        return back()->with('success', __('home.goal.removed'));
    }
}
