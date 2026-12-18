<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var list<array<string, mixed>> $events */
/** @var array<string, int> $stats */
/** @var string $filterStatus */
/** @var string $filterQuery */
/** @var string $filterFacility */
/** @var list<string> $facilities */
/** @var array<string, mixed>|null $user */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Event &amp; Facility Operations</h1>
        <p class="page-sub">Centralized scheduling, conflict-checked facility bookings, and community feedback.</p>
    </div>
    <div class="inline-form">
        <a href="/calendar.ics" class="btn">
            <span class="ems-icon ems-icon-calendar" aria-hidden="true"></span>Export iCal
        </a>
        <?php if ($user !== null): ?>
            <a href="/request" class="btn btn-primary">
                <span class="ems-icon ems-icon-plus" aria-hidden="true"></span>Request Event
            </a>
        <?php else: ?>
            <a href="/register" class="btn btn-primary">
                <span class="ems-icon ems-icon-user" aria-hidden="true"></span>Create Account
            </a>
        <?php endif; ?>
    </div>
</div>

<section class="kpi-grid" aria-label="Operational Metrics">
    <div class="kpi-card">
        <div class="kpi-head"><span>Ongoing Now</span><span class="ems-icon ems-icon-clock" aria-hidden="true"></span></div>
        <div class="kpi-val"><?= (int) $stats['events_ongoing'] ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span>Approved Upcoming</span><span class="ems-icon ems-icon-check" aria-hidden="true"></span></div>
        <div class="kpi-val"><?= (int) $stats['events_active'] ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span>Pending Review</span><span class="ems-icon ems-icon-list" aria-hidden="true"></span></div>
        <div class="kpi-val"><?= (int) $stats['events_pending'] ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span>Active Members</span><span class="ems-icon ems-icon-user" aria-hidden="true"></span></div>
        <div class="kpi-val"><?= (int) $stats['users_active'] ?></div>
    </div>
</section>

<div class="panel">
    <div class="panel-body">
        <form method="get" action="/" class="filter-bar">
            <input type="search" name="q" class="input" aria-label="Search events" placeholder="Search title, description, or facility..." value="<?= Security::escape($filterQuery) ?>">
            <select name="status" class="select" aria-label="Filter by status">
                <option value="">All Statuses</option>
                <?php foreach (['ongoing' => 'Ongoing', 'active' => 'Approved', 'pending' => 'Pending', 'completed' => 'Completed', 'denied' => 'Denied'] as $k => $lbl): ?>
                    <option value="<?= $k ?>" <?= $filterStatus === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
            </select>
            <select name="facility" class="select" aria-label="Filter by facility">
                <option value="">All Facilities</option>
                <?php foreach ($facilities as $fac): ?>
                    <option value="<?= Security::escape($fac) ?>" <?= $filterFacility === $fac ? 'selected' : '' ?>><?= Security::escape($fac) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">
                <span class="ems-icon ems-icon-search" aria-hidden="true"></span>Filter
            </button>
        </form>
    </div>
</div>

<?php if ($events === []): ?>
    <div class="panel">
        <div class="panel-body">No events match the current filter criteria.</div>
    </div>
<?php else: ?>
    <section class="event-grid" aria-label="Scheduled Events">
        <?php foreach ($events as $ev): ?>
            <article class="event-card">
                <div class="event-card-top">
                    <h2 class="event-card-title">
                        <a href="/event?id=<?= (int) $ev['id'] ?>"><?= Security::escape((string) $ev['title']) ?></a>
                    </h2>
                    <span class="badge badge-<?= in_array((string) $ev['status'], ['pending', 'active', 'denied', 'ongoing', 'completed'], true) ? (string) $ev['status'] : 'pending' ?>"><?= Security::escape((string) $ev['status']) ?></span>
                </div>
                <p class="event-card-desc"><?= Security::escape((string) $ev['description']) ?></p>
                <div class="event-meta">
                    <span class="meta-item"><span class="ems-icon ems-icon-sm ems-icon-building" aria-hidden="true"></span><?= Security::escape((string) $ev['facility']) ?></span>
                    <span class="meta-item"><span class="ems-icon ems-icon-sm ems-icon-clock" aria-hidden="true"></span><?= Security::escape((string) $ev['event_start']) ?></span>
                    <span class="meta-item"><span class="ems-icon ems-icon-sm ems-icon-user" aria-hidden="true"></span><?= Security::escape((string) $ev['organizer']) ?></span>
                    <span class="meta-item"><span class="ems-icon ems-icon-sm ems-icon-thumb-up" aria-hidden="true"></span><?= (int) $ev['likes'] ?></span>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
