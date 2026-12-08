<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OrganiserToday;
use App\Services\OwnLeaderboards;
use App\Services\Powers;
use App\Services\StudentHome;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The start page "/". Students get their home page (Task #92): their points in total and per
 * category (N7, 9 November), their leaderboards, highlighted first (leaderboards redesign,
 * 9 November), the next event, events open for applications and recent points. Everyone else gets their own leaderboard (Task #54, UC-1.2): the leaderboards
 * they may see. A box opens the Leaderboards page with that leaderboard selected.
 */
class LeaderboardController extends Controller
{
    public function index(Request $request, StudentHome $home, OwnLeaderboards $own, OrganiserToday $today, Powers $powers): Response|HttpResponse
    {
        $user = $request->user();

        // Admins work in the Filament panel
        if ($powers->isSystemAdmin($user)) {
            return Inertia::location('/admin');
        }

        // Someone who earns points gets the student Home; someone who also runs events finds their
        // day at /today, linked from Home (Task #171).
        if ($powers->earnsPoints($user)) {
            return Inertia::render('Home', [
                'name' => $user->name,
                ...$home->for($user),
                ...$own->for($user),
            ]);
        }

        // People who run events start on Today (Sprint 5, U2): the day's work, with their
        // leaderboards below. The full leaderboard list stays at /leaderboards.
        if ($powers->organises($user)) {
            return $this->todayPage($user, $today, $own);
        }

        return Inertia::render('Leaderboard/Index', $own->for($user));
    }

    /**
     * The organiser's day on its own address (Task #171), for someone who also earns points: their
     * Home is the student Home, and this is the other half.
     */
    public function today(Request $request, OrganiserToday $today, OwnLeaderboards $own, Powers $powers): Response
    {
        abort_unless($powers->organises($request->user()), 403);

        return $this->todayPage($request->user(), $today, $own);
    }

    private function todayPage(User $user, OrganiserToday $today, OwnLeaderboards $own): Response
    {
        return Inertia::render('Teacher/Today', [
            'name' => $user->name,
            ...$today->for($user),
            ...$own->for($user),
        ]);
    }
}
