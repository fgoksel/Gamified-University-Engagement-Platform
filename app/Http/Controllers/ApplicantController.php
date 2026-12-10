<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventApplication;
use App\Models\User;
use App\Notifications\MessageFromOrganiserNotification;
use App\Services\ApplicantReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Applied students" tab of an event (Task #41, UC-1.6).
 */
class ApplicantController extends Controller
{
    public function __construct(private ApplicantReviewService $review) {}

    public function index(Request $request, Event $event): Response
    {
        $this->authorizeReview($request, $event);

        return Inertia::render('Events/Applicants', [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'capacity' => $event->capacity,
                'application_type' => $event->application_type,
                'status' => $event->status,
                'application_deadline' => $event->application_deadline?->toIso8601String(),
                // Once it started, the list shows who checked in (Sprint 5, U19).
                'started' => $event->event_starts_at !== null && $event->event_starts_at->isPast(),
            ],
            'applicants' => $this->review->applicants($event),
        ]);
    }

    public function select(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeReview($request, $event);

        $data = $request->validate([
            'selected' => ['present', 'array'],
            'selected.*' => ['integer'],
            'expand_capacity' => ['sometimes', 'boolean'],
        ]);

        $this->review->saveSelection(
            $request->user(),
            $event,
            $data['selected'],
            (bool) ($data['expand_capacity'] ?? false),
        );

        return back()->with('success', __('events.applicants.applicant_selections_successfully_saved'));
    }

    public function reject(Request $request, Event $event, EventApplication $application): RedirectResponse
    {
        $this->authorizeReview($request, $event);
        abort_unless($application->event_id === $event->id, 404);

        $this->review->reject($request->user(), $event, $application);

        return back()->with('success', __('events.applicants.the_student_was_removed'));
    }

    /**
     * The applicants as a CSV file for a spreadsheet (Sprint 5, U19): name, Neptun code, status, when
     * they applied, whether they checked in and their points. A person reads the headings, so they
     * come from the dictionary in the organiser's language.
     */
    public function export(Request $request, Event $event): StreamedResponse
    {
        $this->authorizeReview($request, $event);

        $rows = $this->review->applicants($event);
        $statuses = [
            EventApplication::PENDING => __('events.applicants.pending'),
            EventApplication::ACCEPTED => __('events.applicants.accepted'),
            EventApplication::WAITLISTED => __('events.applicants.waitlisted'),
            EventApplication::REJECTED => __('events.applicants.rejected'),
            EventApplication::WITHDRAWN => __('events.applicants.withdrawn'),
        ];

        return response()->streamDownload(function () use ($rows, $statuses) {
            $out = fopen('php://output', 'w');
            // A byte order mark, so a spreadsheet reads the accents of the names.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                __('events.applicants.csv_name'), __('events.applicants.csv_neptun_code'), __('events.applicants.csv_status'),
                __('events.applicants.csv_applied'), __('events.applicants.csv_checked_in'), __('events.applicants.csv_points'),
            ]);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $this->asText($row['student']['name']),
                    $this->asText($row['student']['neptun_code']),
                    $statuses[$row['status']] ?? $row['status'],
                    $row['applied_at'] ? Carbon::parse($row['applied_at'])->format('Y-m-d H:i') : '',
                    $row['is_credited'] ? __('common.yes') : __('common.no'),
                    $row['points']['total'],
                ]);
            }

            fclose($out);
        }, 'applicants-'.$event->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * "E-mail accepted students" (Sprint 5, U19): one message to everyone with a place. At most five
     * messages per event an hour, so it cannot become a spam tool.
     */
    public function email(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeReview($request, $event);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
        ], [
            'subject.required' => __('events.applicants.email_needs_subject'),
            'message.required' => __('events.applicants.email_needs_message'),
        ]);

        $key = 'applicant-email:'.$request->user()->id.':'.$event->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->with('error', __('events.applicants.email_too_many', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]));
        }

        $students = User::query()
            ->whereIn('id', EventApplication::query()->where('event_id', $event->id)->where('status', EventApplication::ACCEPTED)->select('student_id'))
            ->where('status', 'active')
            ->get();

        if ($students->isEmpty()) {
            return back()->with('error', __('events.applicants.email_nobody'));
        }

        RateLimiter::hit($key, 3600);
        $organiser = $request->user();

        Notification::send($students, new MessageFromOrganiserNotification(
            $event->id, $event->title, trim($data['subject']), trim($data['message']), $organiser->name, $organiser->email,
        ));

        return back()->with('success', trans_choice('events.applicants.email_sent', $students->count()));
    }

    private function authorizeReview(Request $request, Event $event): void
    {
        abort_unless($this->review->mayReview($request->user(), $event), 403);
    }

    /**
     * A cell that starts with =, +, -, @, a tab or a carriage return runs as a formula when the file
     * opens in a spreadsheet (CSV injection). A leading apostrophe makes the spreadsheet show it as text.
     * Names come from whoever invites or imports people, so a name can start like that; a Neptun code is
     * six letters or digits, and goes through here only to be safe.
     */
    private function asText(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
