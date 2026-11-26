<?php

namespace App\Http\Controllers;

use App\Models\PointTransaction;
use App\Models\User;
use App\Services\QrImage;
use App\Services\QrPassport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "My QR passport" (Task #52): the code a student shows so an organiser can
 * confirm their attendance with "Scan attendance" (Task #43). It changes every 7 seconds
 * (Task #100); the page asks for the next one when the current one runs out.
 */
class PassportController extends Controller
{
    public function show(Request $request, QrPassport $passport, QrImage $images): Response
    {
        $student = $request->user();
        $code = $passport->issue($student);

        return Inertia::render('Passport/Show', [
            'passport' => [
                // Drawn on the server (Task #46) and sent as an image, so no QR library is needed in the browser.
                'image' => 'data:image/svg+xml;base64,'.base64_encode($images->svg($code, 512)),
                'name' => $student->name,
                'neptun_code' => $student->neptun_code,
                // Task #100: the code changes every 7 seconds, in step with the server's clock.
                'refresh_every' => QrPassport::REFRESH,
                'next_in' => $passport->secondsToNext(),
                // Sprint 5 (U7): the latest credit of the last few minutes, so the passport turns into
                // a success card on the student's own phone after an organiser scans it.
                'last_credit' => $this->lastCredit($student),
            ],
        ]);
    }

    /** How long after a credit the passport still shows it. */
    public const SUCCESS_SECONDS = 120;

    /**
     * @return array{id: int, event: ?string, points: int}|null
     */
    private function lastCredit(User $student): ?array
    {
        $credit = PointTransaction::query()
            ->counting()
            ->where('student_id', $student->id)
            ->where('type', PointTransaction::CREDIT)
            ->where('created_at', '>=', now()->subSeconds(self::SUCCESS_SECONDS))
            ->with('event:id,title')
            ->latest('created_at')
            ->latest('id')
            ->first();

        return $credit === null ? null : [
            'id' => $credit->id,
            'event' => $credit->event?->title,
            'points' => $credit->points,
        ];
    }
}
