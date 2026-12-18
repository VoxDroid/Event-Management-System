<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use PDO;

final class CalendarService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Build a structured calendar month grid with scheduled events per day.
     *
     * @return array{year: int, month: int, label: string, leading_blanks: int, days: list<array{day: int, date: string, events: list<array<string, mixed>>}>}
     */
    public function buildMonth(int $year, int $month): array
    {
        $month = max(1, min(12, $month));
        $firstDayTs = mktime(0, 0, 0, $month, 1, $year);
        $daysInMonth = (int) date('t', $firstDayTs);
        $leadingBlanks = (int) date('w', $firstDayTs);

        $startBound = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $endBound = sprintf('%04d-%02d-%02d 23:59:59', $year, $month, $daysInMonth);

        $stmt = $this->pdo->prepare("
            SELECT id, title, facility, status, event_start, event_end
            FROM events
            WHERE status IN ('active', 'ongoing', 'pending', 'completed')
              AND event_start <= :end
              AND event_end >= :start
            ORDER BY event_start ASC
        ");
        $stmt->execute([':start' => $startBound, ':end' => $endBound]);
        $events = $stmt->fetchAll();

        $days = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $d);
            $dayEvents = [];
            foreach ($events as $ev) {
                $evStartDate = substr((string) $ev['event_start'], 0, 10);
                $evEndDate = substr((string) $ev['event_end'], 0, 10);
                if ($dateStr >= $evStartDate && $dateStr <= $evEndDate) {
                    $dayEvents[] = $ev;
                }
            }
            $days[] = [
                'day' => $d,
                'date' => $dateStr,
                'events' => $dayEvents,
            ];
        }

        return [
            'year' => $year,
            'month' => $month,
            'label' => date('F Y', $firstDayTs),
            'leading_blanks' => $leadingBlanks,
            'days' => $days,
        ];
    }

    /**
     * Export approved/ongoing events as RFC 5545 iCalendar (.ics).
     */
    public function exportIcs(): string
    {
        $rows = $this->pdo->query("
            SELECT id, title, description, facility, event_start, event_end
            FROM events
            WHERE status IN ('active', 'ongoing')
            ORDER BY event_start ASC
        ")->fetchAll();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//VoxDroid//Event Management System 2.0//EN',
            'CALSCALE:GREGORIAN',
        ];

        foreach ($rows as $row) {
            $dtStart = date('Ymd\THis\Z', strtotime((string) $row['event_start']));
            $dtEnd = date('Ymd\THis\Z', strtotime((string) $row['event_end']));
            $summary = str_replace(["\r", "\n", ',', ';'], [' ', ' ', '\,', '\;'], (string) $row['title']);
            $location = str_replace(["\r", "\n", ',', ';'], [' ', ' ', '\,', '\;'], (string) $row['facility']);
            $desc = str_replace(["\r", "\n", ',', ';'], [' ', '\n', '\,', '\;'], (string) $row['description']);

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:ems-event-' . (int) $row['id'] . '@voxdroid.local';
            $lines[] = 'DTSTART:' . $dtStart;
            $lines[] = 'DTEND:' . $dtEnd;
            $lines[] = 'SUMMARY:' . $summary;
            $lines[] = 'LOCATION:' . $location;
            $lines[] = 'DESCRIPTION:' . $desc;
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }
}
