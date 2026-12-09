<?php

namespace App\Http\Controllers;

use App\Models\Challenge;
use App\Models\Topic;
use App\Services\AreaLeaderboards;
use App\Services\Challenges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Course challenges on the Leaderboards page (Sprint 5, U27, P5): set one for an area, or end one.
 */
class ChallengeController extends Controller
{
    public function store(Request $request, Challenges $challenges): RedirectResponse
    {
        $topic = Topic::query()->findOrFail($request->integer('topic_id'));

        $challenge = $challenges->create($request->user(), $topic, $request->only([
            'title', 'events_required', 'share_percent', 'ends_on', 'badge_name', 'badge_icon',
        ]));

        return back()->with('success', __('challenges.created', ['title' => $challenge->title]));
    }

    public function destroy(Request $request, Challenge $challenge, Challenges $challenges): RedirectResponse
    {
        abort_unless($challenges->enabled() && app(AreaLeaderboards::class)->canManage($request->user(), $challenge->topic), 403);

        $challenge->delete();

        return back()->with('success', __('challenges.deleted', ['title' => $challenge->title]));
    }
}
