<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * "Add to calendar" (Sprint 5, U17): one event as an iCalendar file that Google Calendar, Outlook
 * and Apple Calendar open. Whoever may see the event may download it; times are written in UTC,
 * so every calendar shows them in its own time zone.
 */
class EventCalendarController extends Controller
{
    public function show(Request $request, Event $event): Response
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $event), 404);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.config('app.name').'//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:event-'.$event->id.'@'.$request->getHost(),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$event->event_starts_at->copy()->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$event->event_ends_at->copy()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.$this->escape($event->title),
            'DESCRIPTION:'.$this->escape(trim(($event->description ?? '')."\n\n".url('/events/'.$event->id))),
            'URL:'.url('/events/'.$event->id),
        ];

        if ($event->location) {
            $lines[] = 'LOCATION:'.$this->escape($event->location);
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $body = implode("\r\n", array_map(fn (string $line) => $this->fold($line), $lines))."\r\n";
        $file = Str::slug($event->title) ?: 'event';

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$file.'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** RFC 5545 text: backslash, semicolon, comma and line breaks are escaped. */
    private function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $text);
    }

    /** Lines longer than 75 octets continue on the next line after one space (RFC 5545, 3.1). */
    private function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            // Do not split a UTF-8 character.
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut)."\r\n ";
            $line = substr($line, $cut);
        }

        return $out.$line;
    }
}
