<?php

namespace App\Http\Controllers;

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

        if ($powers->earnsPoints($user)) {
            return Inertia::render('Home', [
                'name' => $user->name,
                ...$home->for($user),
                ...$own->for($user),
            ]);
        }

        // Teachers start on Today (Sprint 5, U2): the day's work, with their leaderboards below.
        // The full leaderboard list stays at /leaderboards.
        if ($powers->organises($user)) {
            return Inertia::render('Teacher/Today', [
                'name' => $user->name,
                ...$today->for($user),
                ...$own->for($user),
            ]);
        }

        return Inertia::render('Leaderboard/Index', $own->for($user));
    }
}
