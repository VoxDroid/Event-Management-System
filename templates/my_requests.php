<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var list<array<string, mixed>> $events */
/** @var string $csrfToken */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">My Event Requests</h1>
        <p class="page-sub">Track approval status, administrator remarks, or withdraw pending requests.</p>
    </div>
    <a href="/request" class="btn btn-primary"><span class="ems-icon ems-icon-plus" aria-hidden="true"></span>New Request</a>
</div>

<div class="panel">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Facility</th>
                    <th>Schedule</th>
                    <th>Status</th>
                    <th>Remarks</th>
                    <th class="act">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($events === []): ?>
                    <tr><td colspan="6">You have not submitted any event requests yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($events as $ev): ?>
                        <tr>
                            <td><a href="/event?id=<?= (int) $ev['id'] ?>"><?= Security::escape((string) $ev['title']) ?></a></td>
                            <td><?= Security::escape((string) $ev['facility']) ?></td>
                            <td><?= Security::escape((string) $ev['event_start']) ?></td>
                            <td><span class="badge badge-<?= in_array((string) $ev['status'], ['pending', 'active', 'denied', 'ongoing', 'completed'], true) ? (string) $ev['status'] : 'pending' ?>"><?= Security::escape((string) $ev['status']) ?></span></td>
                            <td><?= Security::escape((string) $ev['remarks']) ?></td>
                            <td class="act">
                                <?php if ((string) $ev['status'] === 'pending'): ?>
                                    <form method="post" action="/my-requests" class="inline-form">
                                        <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="withdraw">
                                        <input type="hidden" name="event_id" value="<?= (int) $ev['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Withdraw</button>
                                    </form>
                                <?php else: ?>
                                    <span>Locked</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
