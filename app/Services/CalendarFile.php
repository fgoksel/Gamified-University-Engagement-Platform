<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Collection;

/**
 * Events as an iCalendar document (RFC 5545) that Google Calendar, Outlook and Apple Calendar read
 * (Sprint 5, U17): one event for "Add to calendar", or a person's events for their calendar feed.
 * Times are written in UTC, so every calendar shows them in its own time zone.
 */
class CalendarFile
{
    /**
     * @param  iterable<Event>|Collection<int, Event>  $events
     */
    public function document(iterable $events, string $host, ?string $name = null): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.config('app.name').'//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
        ];

        if ($name !== null) {
            $lines[] = 'X-WR-CALNAME:'.$this->escape($name);
            // Calendars that subscribe look again every few hours.
            $lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT4H';
            $lines[] = 'X-PUBLISHED-TTL:PT4H';
        }

        foreach ($events as $event) {
            array_push($lines, ...$this->event($event, $host));
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(fn (string $line) => $this->fold($line), $lines))."\r\n";
    }

    /**
     * @return list<string>
     */
    private function event(Event $event, string $host): array
    {
        $lines = [
            'BEGIN:VEVENT',
            'UID:event-'.$event->id.'@'.$host,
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

        return $lines;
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
