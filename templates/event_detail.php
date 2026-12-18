<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var array<string, mixed> $event */
/** @var list<array<string, mixed>> $comments */
/** @var array<string, mixed>|null $user */
/** @var string $csrfToken */
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= Security::escape((string) $event['title']) ?></h1>
        <p class="page-sub">Organized by <?= Security::escape((string) $event['organizer']) ?> at <?= Security::escape((string) $event['facility']) ?></p>
    </div>
    <span class="badge badge-<?= in_array((string) $event['status'], ['pending', 'active', 'denied', 'ongoing', 'completed'], true) ? (string) $event['status'] : 'pending' ?>"><?= Security::escape((string) $event['status']) ?></span>
</div>

<div class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><span class="ems-icon ems-icon-building" aria-hidden="true"></span>Schedule &amp; Description</h2>
        <div class="inline-form">
            <form method="post" action="/event?id=<?= (int) $event['id'] ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <input type="hidden" name="action" value="vote_event">
                <input type="hidden" name="vote_type" value="like">
                <button type="submit" class="btn btn-sm" aria-label="Like event (<?= (int) $event['likes'] ?>)">
                    <span class="ems-icon ems-icon-sm ems-icon-thumb-up" aria-hidden="true"></span><?= (int) $event['likes'] ?>
                </button>
            </form>
            <form method="post" action="/event?id=<?= (int) $event['id'] ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <input type="hidden" name="action" value="vote_event">
                <input type="hidden" name="vote_type" value="dislike">
                <button type="submit" class="btn btn-sm" aria-label="Dislike event (<?= (int) $event['dislikes'] ?>)">
                    <span class="ems-icon ems-icon-sm ems-icon-thumb-down" aria-hidden="true"></span><?= (int) $event['dislikes'] ?>
                </button>
            </form>
        </div>
    </div>
    <div class="panel-body">
        <p><?= Security::escape((string) $event['description']) ?></p>
        <div class="event-meta">
            <span class="meta-item"><span class="ems-icon ems-icon-sm ems-icon-clock" aria-hidden="true"></span>Start: <?= Security::escape((string) $event['event_start']) ?></span>
            <span class="meta-item"><span class="ems-icon ems-icon-sm ems-icon-clock" aria-hidden="true"></span>End: <?= Security::escape((string) $event['event_end']) ?></span>
            <span class="meta-item"><span class="ems-icon ems-icon-sm ems-icon-building" aria-hidden="true"></span>Duration: <?= (int) $event['duration_minutes'] ?> min</span>
        </div>
        <?php if ((string) $event['remarks'] !== ''): ?>
            <div class="alert alert-info" role="status">
                <span class="ems-icon ems-icon-shield" aria-hidden="true"></span>
                <span>Admin Remarks: <?= Security::escape((string) $event['remarks']) ?></span>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><span class="ems-icon ems-icon-comment" aria-hidden="true"></span>Discussion (<?= count($comments) ?>)</h2>
    </div>
    <div class="panel-body">
        <?php if ($user !== null): ?>
            <form method="post" action="/event?id=<?= (int) $event['id'] ?>" class="field">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <input type="hidden" name="action" value="add_comment">
                <label for="comment-body">Add Comment</label>
                <textarea id="comment-body" name="body" class="textarea" required placeholder="Share logistical notes or questions..."></textarea>
                <div><button type="submit" class="btn btn-primary">Post Comment</button></div>
            </form>
        <?php else: ?>
            <p class="page-sub"><a href="/login">Sign in</a> to post comments or vote on this event.</p>
        <?php endif; ?>
    </div>
    <?php foreach ($comments as $c): ?>
        <div class="comment-item">
            <div class="comment-head">
                <strong><?= Security::escape((string) $c['author']) ?></strong>
                <span><?= Security::escape((string) $c['created_at']) ?></span>
            </div>
            <p><?= Security::escape((string) $c['body']) ?></p>
            <div class="inline-form">
                <form method="post" action="/event?id=<?= (int) $event['id'] ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="vote_comment">
                    <input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>">
                    <input type="hidden" name="vote_type" value="like">
                    <button type="submit" class="btn btn-sm" aria-label="Like comment (<?= (int) $c['likes'] ?>)"><span class="ems-icon ems-icon-sm ems-icon-thumb-up" aria-hidden="true"></span><?= (int) $c['likes'] ?></button>
                </form>
                <form method="post" action="/event?id=<?= (int) $event['id'] ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="vote_comment">
                    <input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>">
                    <input type="hidden" name="vote_type" value="dislike">
                    <button type="submit" class="btn btn-sm" aria-label="Dislike comment (<?= (int) $c['dislikes'] ?>)"><span class="ems-icon ems-icon-sm ems-icon-thumb-down" aria-hidden="true"></span><?= (int) $c['dislikes'] ?></button>
                </form>
                <?php if ($user !== null && ((int) $user['id'] === (int) $c['user_id'] || ($user['role'] ?? '') === 'admin')): ?>
                    <form method="post" action="/event?id=<?= (int) $event['id'] ?>" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                        <input type="hidden" name="action" value="delete_comment">
                        <input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
