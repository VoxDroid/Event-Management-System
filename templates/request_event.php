<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var list<string> $facilities */
/** @var array<string, mixed> $old */
/** @var string $csrfToken */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Submit Event Request</h1>
        <p class="page-sub">Bookings are checked in real time against confirmed facility schedules.</p>
    </div>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-error" role="alert"><span class="ems-icon ems-icon-close" aria-hidden="true"></span><span><?= Security::escape((string) $error) ?></span></div>
<?php endif; ?>

<div class="panel">
    <div class="panel-body">
        <div class="alert alert-info" role="status" aria-live="polite" data-conflict-status>Select a facility and time window to check availability.</div>
        <form method="post" action="/request" data-conflict-form>
            <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
            <div class="field">
                <label for="ev-title">Event Title</label>
                <input id="ev-title" name="title" class="input" required maxlength="120" value="<?= Security::escape((string) ($old['title'] ?? '')) ?>">
            </div>
            <div class="field">
                <label for="ev-facility">Facility</label>
                <select id="ev-facility" name="facility" class="select" required>
                    <?php foreach ($facilities as $fac): ?>
                        <option value="<?= Security::escape($fac) ?>" <?= (($old['facility'] ?? '') === $fac) ? 'selected' : '' ?>><?= Security::escape($fac) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-grid-2">
                <div class="field">
                    <label for="ev-start">Start Date &amp; Time</label>
                    <input id="ev-start" type="datetime-local" name="event_start" class="input" required value="<?= Security::escape((string) ($old['event_start'] ?? '')) ?>">
                </div>
                <div class="field">
                    <label for="ev-end">End Date &amp; Time</label>
                    <input id="ev-end" type="datetime-local" name="event_end" class="input" required value="<?= Security::escape((string) ($old['event_end'] ?? '')) ?>">
                </div>
            </div>
            <div class="field">
                <label for="ev-desc">Description</label>
                <textarea id="ev-desc" name="description" class="textarea" required><?= Security::escape((string) ($old['description'] ?? '')) ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary">
                <span class="ems-icon ems-icon-plus" aria-hidden="true"></span>Submit Request
            </button>
        </form>
    </div>
</div>
