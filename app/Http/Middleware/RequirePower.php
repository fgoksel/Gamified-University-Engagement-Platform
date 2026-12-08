<?php

namespace App\Http\Middleware;

use App\Services\Powers;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only for a person with the given power (Task #171), asked of
 * App\Services\Powers: "earns-points" or "organises". It replaces the account-wide permissions the
 * student and teacher account types gave: the QR passport and scanner are for people who earn
 * points, tag requests for people who run events.
 *
 * Usage in routes: ->middleware('power:earns-points')
 */
class RequirePower
{
    public function handle(Request $request, Closure $next, string $power): Response
    {
        $user = $request->user();
        $powers = app(Powers::class);

        $allowed = $user !== null && match ($power) {
            'earns-points' => $powers->earnsPoints($user),
            'organises' => $powers->organises($user),
        };

        abort_unless($allowed, 403);

        return $next($request);
    }
}
