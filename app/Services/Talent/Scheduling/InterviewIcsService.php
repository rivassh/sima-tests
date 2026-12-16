<?php

namespace App\Services\Talent\Scheduling;

use App\Models\Candidate;
use App\Models\Interview;
use App\Models\User;

/**
 * ICS calendar invite generation for interviews (task-wbs-030).
 *
 * Produces RFC 5545-compliant .ics files that can be attached to
 * interview reminder emails or downloaded by interviewers/candidates.
 */
class InterviewIcsService
{
    public const PROD_ID = '-//Sima HR//Interview Scheduler 1.0//EN';
    public const CAL_NAME = 'Sima HR — Interviews';

    /**
     * Generate an ICS calendar invite for an interview.
     *
     * @return string ICS file content
     */
    public function generate(Interview $interview): string
    {
        $candidate = $interview->candidate;
        $interviewer = $interview->interviewer;
        $start = \Carbon\Carbon::parse($interview->scheduled_at);
        $duration = (int) ($interview->duration_minutes ?: InterviewScheduler::SLOT_DURATION_MINUTES);
        $end = $interview->ends_at ?? $start->copy()->addMinutes($duration);
        $uid = sprintf('%s@sima.local', $interview->id);
        $stamp = now()->utc()->format('Ymd\THis\Z');
        $dtStart = $start->utc()->format('Ymd\THis\Z');
        $dtEnd = $end->utc()->format('Ymd\THis\Z');
        $summary = $interview->title;
        $description = $this->escapeText($interview->description ?? '');
        $location = $this->escapeText($interview->location ?? ($interview->video_link ?? ''));
        $organizerEmail = $interviewer?->email ?? 'noreply@sima.local';
        $organizerName = $this->paramValue($interviewer?->name ?? 'Sima HR');
        $attendeeEmail = $candidate?->email ?? 'noreply@sima.local';
        $attendeeName = $this->paramValue($candidate?->full_name ?? 'Candidate');

        $lines = [];
        $lines[] = 'BEGIN:VCALENDAR';
        $lines[] = 'VERSION:2.0';
        $lines[] = 'PRODID:' . self::PROD_ID;
        $lines[] = 'CALSCALE:GREGORIAN';
        $lines[] = 'METHOD:REQUEST';
        $lines[] = 'X-WR-CALNAME:' . self::CAL_NAME;
        $lines[] = 'X-WR-TIMEZONE:UTC';
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:' . $uid;
        $lines[] = 'DTSTAMP:' . $stamp;
        $lines[] = 'DTSTART:' . $dtStart;
        $lines[] = 'DTEND:' . $dtEnd;
        $lines[] = 'SUMMARY:' . $this->escapeText($summary);
        if (trim($description) !== '') {
            $lines[] = 'DESCRIPTION:' . $description;
        }
        if (trim($location) !== '') {
            $lines[] = 'LOCATION:' . $location;
        }
        $lines[] = 'ORGANIZER;CN=' . $organizerName . ':mailto:' . $organizerEmail;
        $lines[] = 'ATTENDEE;CN=' . $attendeeName . ';ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:' . $attendeeEmail;
        $lines[] = 'STATUS:CONFIRMED';
        $lines[] = 'TRANSP:OPAQUE';
        $lines[] = 'BEGIN:VALARM';
        $lines[] = 'ACTION:DISPLAY';
        $lines[] = 'DESCRIPTION:Reminder: ' . $this->escapeText($summary);
        $lines[] = 'TRIGGER:-PT15M';
        $lines[] = 'END:VALARM';
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $folded = array_map(fn (string $line): string => $this->foldLine($line), $lines);

        return implode("\r\n", $folded) . "\r\n";
    }

    /**
     * Escape text for ICS folding and special characters.
     */
    private function escapeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
    }

    /**
     * Escape a parameter value (e.g. CN) and DQUOTE-wrap it when it
     * contains characters that would break parameter parsing.
     */
    private function paramValue(string $value): string
    {
        $escaped = $this->escapeText($value);

        if (str_contains($escaped, ':') || str_contains($escaped, '"')) {
            return '"' . str_replace('"', '', $escaped) . '"';
        }

        return $escaped;
    }

    /**
     * Fold a content line to at most 75 octets per RFC 5545 section 3.1,
     * continuing on lines prefixed with a single space. Never splits a
     * multi-byte UTF-8 character.
     */
    private function foldLine(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $segments = [];
        $current = '';
        $limit = 75;

        foreach (mb_str_split($line) as $char) {
            if ($current !== '' && strlen($current) + strlen($char) > $limit) {
                $segments[] = $current;
                $current = $char;
                $limit = 74;
            } else {
                $current .= $char;
            }
        }
        $segments[] = $current;

        return implode("\r\n ", $segments);
    }

    /**
     * Get the filename for an interview ICS invite.
     */
    public function filename(Interview $interview): string
    {
        return 'interview-' . $interview->id . '.ics';
    }
}
