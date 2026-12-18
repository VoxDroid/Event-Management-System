<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var array{year: int, month: int, label: string, leading_blanks: int, days: list<array{day: int, date: string, events: list<array<string, mixed>>}>} $calendar */
$prevMonth = $calendar['month'] === 1 ? 12 : $calendar['month'] - 1;
$prevYear = $calendar['month'] === 1 ? $calendar['year'] - 1 : $calendar['year'];
$nextMonth = $calendar['month'] === 12 ? 1 : $calendar['month'] + 1;
$nextYear = $calendar['month'] === 12 ? $calendar['year'] + 1 : $calendar['year'];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Facility Calendar — <?= Security::escape($calendar['label']) ?></h1>
        <p class="page-sub">Inspect scheduled reservations by date and export RFC 5545 iCal feeds.</p>
    </div>
    <div class="inline-form">
        <a class="btn" href="/calendar?year=<?= $prevYear ?>&amp;month=<?= $prevMonth ?>">Prev Month</a>
        <a class="btn" href="/calendar?year=<?= $nextYear ?>&amp;month=<?= $nextMonth ?>">Next Month</a>
        <a class="btn btn-primary" href="/calendar.ics">
            <span class="ems-icon ems-icon-calendar" aria-hidden="true"></span>Download .ics
        </a>
    </div>
</div>

<div class="cal-grid" role="grid" aria-label="Monthly Event Calendar">
    <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dow): ?>
        <div class="cal-dow" role="columnheader"><?= $dow ?></div>
    <?php endforeach; ?>
    <?php for ($b = 0; $b < $calendar['leading_blanks']; $b++): ?>
        <div class="cal-cell blank" aria-hidden="true"></div>
    <?php endfor; ?>
    <?php foreach ($calendar['days'] as $day): ?>
        <div class="cal-cell" role="gridcell">
            <div class="cal-day-num"><?= (int) $day['day'] ?></div>
            <?php foreach ($day['events'] as $ev): ?>
                <a class="cal-pill" href="/event?id=<?= (int) $ev['id'] ?>" title="<?= Security::escape((string) $ev['title'] . ' — ' . (string) $ev['facility']) ?>">
                    <?= Security::escape((string) $ev['title']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>
