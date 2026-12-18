<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use DateTimeImmutable;
use DateTimeZone;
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
        $year = max(1970, min(2100, $year));
        $month = max(1, min(12, $month));

        $firstDay = new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $month));
        $nextMonth = $firstDay->modify('+1 month');
        $daysInMonth = (int) $firstDay->format('t');
        $leadingBlanks = (int) $firstDay->format('w');

        $stmt = $this->pdo->prepare("
            SELECT id, title, facility, status, event_start, event_end
            FROM events
            WHERE status IN ('active', 'ongoing', 'pending', 'completed')
              AND event_start < :next_month
              AND event_end > :month_start
            ORDER BY event_start ASC
        ");
        $stmt->execute([
            ':month_start' => $firstDay->format('Y-m-d H:i:s'),
            ':next_month' => $nextMonth->format('Y-m-d H:i:s'),
        ]);
        $events = $stmt->fetchAll();

        $days = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayStartDt = new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $d));
            $dayStart = $dayStartDt->format('Y-m-d H:i:s');
            $nextDayStart = $dayStartDt->modify('+1 day')->format('Y-m-d H:i:s');
            $dateStr = $dayStartDt->format('Y-m-d');
            $dayEvents = [];
            foreach ($events as $ev) {
                if ((string) $ev['event_start'] < $nextDayStart && (string) $ev['event_end'] > $dayStart) {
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
            'label' => $firstDay->format('F Y'),
            'leading_blanks' => $leadingBlanks,
            'days' => $days,
        ];
    }

    /**
     * Export approved/ongoing events as RFC 5545 iCalendar (.ics) with UTC timestamps, DTSTAMP, escaping, and 75-octet line folding.
     */
    public function exportIcs(?string $now = null): string
    {
        $rows = $this->pdo->query("
            SELECT id, title, description, facility, event_start, event_end
            FROM events
            WHERE status IN ('active', 'ongoing')
            ORDER BY event_start ASC
        ")->fetchAll();

        $utc = new DateTimeZone('UTC');
        $dtStamp = ($now !== null ? new DateTimeImmutable($now) : new DateTimeImmutable('now', $utc))
            ->setTimezone($utc)
            ->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//VoxDroid//Event Management System 2.2//EN',
            'CALSCALE:GREGORIAN',
        ];

        foreach ($rows as $row) {
            $dtStart = (new DateTimeImmutable((string) $row['event_start']))->setTimezone($utc)->format('Ymd\THis\Z');
            $dtEnd = (new DateTimeImmutable((string) $row['event_end']))->setTimezone($utc)->format('Ymd\THis\Z');

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = self::foldLine('UID:ems-event-' . (int) $row['id'] . '@voxdroid.local');
            $lines[] = 'DTSTAMP:' . $dtStamp;
            $lines[] = 'DTSTART:' . $dtStart;
            $lines[] = 'DTEND:' . $dtEnd;
            $lines[] = self::foldLine('SUMMARY:' . self::escapeIcsText((string) $row['title']));
            $lines[] = self::foldLine('LOCATION:' . self::escapeIcsText((string) $row['facility']));
            $lines[] = self::foldLine('DESCRIPTION:' . self::escapeIcsText((string) $row['description']));
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }

    private static function escapeIcsText(string $value): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $value);
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $normalized);
    }

    private static function foldLine(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        $chunk = '';
        $limit = 75;
        $chars = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($chars as $ch) {
            if (strlen($chunk) + strlen($ch) > $limit) {
                $out .= $chunk . "\r\n ";
                $chunk = $ch;
                $limit = 74;
            } else {
                $chunk .= $ch;
            }
        }
        return $out . $chunk;
    }
}
