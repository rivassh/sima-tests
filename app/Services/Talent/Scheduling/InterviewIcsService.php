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
        $end = $interview->ends_at ?? $start->copy()->addMinutes($interview->duration_minutes);
        $uid = sprintf('%s@sima.local', $interview->id);
        $stamp = now()->utc()->format('Ymd\THis\Z');
        $dtStart = $start->utc()->format('Ymd\THis\Z');
        $dtEnd = $end->utc()->format('Ymd\THis\Z');
        $summary = $interview->title;
        $description = $this->escapeText($interview->description ?? '');
        $location = $this->escapeText($interview->location ?? ($interview->video_link ?? ''));
        $organizerEmail = $interviewer?->email ?? 'noreply@sima.local';
        $organizerName = $this->escapeText($interviewer?->name ?? 'Sima HR');
        $attendeeEmail = $candidate->email;
        $attendeeName = $this->escapeText($candidate->full_name);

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
        $lines[] = 'DESCRIPTION:' . $description;
        $lines[] = 'LOCATION:' . $location;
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

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Escape text for ICS folding and special characters.
     */
    private function escapeText(string $text): string
    {
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
    }

    /**
     * Get the filename for an interview ICS invite.
     */
    public function filename(Interview $interview): string
    {
        return 'interview-' . $interview->id . '.ics';
    }
}
