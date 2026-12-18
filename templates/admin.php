<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var string $tab */
/** @var array<string, int> $stats */
/** @var list<array<string, mixed>> $events */
/** @var list<array<string, mixed>> $users */
/** @var list<array<string, mixed>> $comments */
/** @var string $csrfToken */
/** @var array<string, mixed>|null $user */
$isSuperAdmin = $user !== null && (int) ($user['can_delete_user'] ?? 0) === 1 && (int) ($user['can_review_request'] ?? 0) === 1;
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Administration Console</h1>
        <p class="page-sub">Approve facility bookings, manage role permissions, moderate comments, and export JSON backups.</p>
    </div>
    <?php if ($isSuperAdmin): ?>
        <form method="post" action="/admin" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
            <input type="hidden" name="action" value="export_backup">
            <button type="submit" class="btn btn-primary">
                <span class="ems-icon ems-icon-database" aria-hidden="true"></span>Export Backup JSON
            </button>
        </form>
    <?php endif; ?>
</div>

<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-head"><span>Total Events</span><span class="ems-icon ems-icon-calendar" aria-hidden="true"></span></div>
        <div class="kpi-val"><?= (int) $stats['events_total'] ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span>Pending Queue</span><span class="ems-icon ems-icon-clock" aria-hidden="true"></span></div>
        <div class="kpi-val"><?= (int) $stats['events_pending'] ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span>Total Users</span><span class="ems-icon ems-icon-user" aria-hidden="true"></span></div>
        <div class="kpi-val"><?= (int) $stats['users_total'] ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span>Comments</span><span class="ems-icon ems-icon-comment" aria-hidden="true"></span></div>
        <div class="kpi-val"><?= (int) $stats['comments_total'] ?></div>
    </div>
</section>

<nav class="tabs" aria-label="Admin Sections">
    <a class="tab <?= $tab === 'events' ? 'active' : '' ?>" href="/admin?tab=events"<?= $tab === 'events' ? ' aria-current="page"' : '' ?>><span class="ems-icon ems-icon-calendar" aria-hidden="true"></span>Events</a>
    <a class="tab <?= $tab === 'users' ? 'active' : '' ?>" href="/admin?tab=users"<?= $tab === 'users' ? ' aria-current="page"' : '' ?>><span class="ems-icon ems-icon-user" aria-hidden="true"></span>Users</a>
    <a class="tab <?= $tab === 'comments' ? 'active' : '' ?>" href="/admin?tab=comments"<?= $tab === 'comments' ? ' aria-current="page"' : '' ?>><span class="ems-icon ems-icon-comment" aria-hidden="true"></span>Comments</a>
    <a class="tab <?= $tab === 'database' ? 'active' : '' ?>" href="/admin?tab=database"<?= $tab === 'database' ? ' aria-current="page"' : '' ?>><span class="ems-icon ems-icon-database" aria-hidden="true"></span>Database</a>
</nav>

<?php if ($tab === 'users'): ?>
    <div class="panel">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th class="act">Manage</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?= (int) $u['id'] ?></td>
                            <td><?= Security::escape((string) $u['username']) ?></td>
                            <td><?= Security::escape((string) $u['email']) ?></td>
                            <td><span class="badge badge-active"><?= Security::escape((string) $u['role']) ?></span></td>
                            <td><span class="badge <?= (int) $u['is_active'] === 1 ? 'badge-ongoing' : 'badge-denied' ?>"><?= (int) $u['is_active'] === 1 ? 'active' : 'suspended' ?></span></td>
                            <td class="act">
                                <form method="post" action="/admin" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="toggle_user_active">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm"><?= (int) $u['is_active'] === 1 ? 'Suspend' : 'Activate' ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php elseif ($tab === 'comments'): ?>
    <div class="panel">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Author</th>
                        <th>Comment</th>
                        <th class="act">Moderation</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($comments as $c): ?>
                        <tr>
                            <td><?= Security::escape((string) $c['event_title']) ?></td>
                            <td><?= Security::escape((string) $c['author']) ?></td>
                            <td><?= Security::escape((string) $c['body']) ?></td>
                            <td class="act">
                                <form method="post" action="/admin" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="delete_comment">
                                    <input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php elseif ($tab === 'database'): ?>
    <div class="panel">
        <div class="panel-head"><h2 class="panel-title"><span class="ems-icon ems-icon-database" aria-hidden="true"></span>Portable JSON Backup &amp; Restore</h2></div>
        <div class="panel-body">
            <form method="post" action="/admin">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <input type="hidden" name="action" value="restore_backup">
                <div class="field">
                    <label for="backup-json">Paste Backup JSON Payload</label>
                    <textarea id="backup-json" name="backup_json" class="textarea" required></textarea>
                </div>
                <button type="submit" class="btn btn-danger">Restore Database</button>
            </form>
        </div>
    </div>
<?php else: ?>
    <div class="panel">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Organizer</th>
                        <th>Facility</th>
                        <th>Start</th>
                        <th>Status</th>
                        <th class="act">Review</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($events as $ev): ?>
                        <tr>
                            <td><a href="/event?id=<?= (int) $ev['id'] ?>"><?= Security::escape((string) $ev['title']) ?></a></td>
                            <td><?= Security::escape((string) $ev['organizer']) ?></td>
                            <td><?= Security::escape((string) $ev['facility']) ?></td>
                            <td><?= Security::escape((string) $ev['event_start']) ?></td>
                            <td><span class="badge badge-<?= in_array((string) $ev['status'], ['pending', 'active', 'denied', 'ongoing', 'completed'], true) ? (string) $ev['status'] : 'pending' ?>"><?= Security::escape((string) $ev['status']) ?></span></td>
                            <td class="act">
                                <form method="post" action="/admin" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="review_event">
                                    <input type="hidden" name="event_id" value="<?= (int) $ev['id'] ?>">
                                    <input type="hidden" name="remarks" value="Reviewed via Admin Console.">
                                    <button type="submit" name="decision" value="active" class="btn btn-sm">Approve</button>
                                    <button type="submit" name="decision" value="denied" class="btn btn-sm btn-danger">Deny</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
