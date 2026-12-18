<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var array<string, mixed> $user */
/** @var string $csrfToken */
?>
<div class="narrow-wrap">
    <div class="panel">
        <div class="panel-head">
            <h1 class="panel-title"><span class="ems-icon ems-icon-user" aria-hidden="true"></span>Profile — <?= Security::escape((string) $user['username']) ?></h1>
            <span class="badge badge-active"><?= Security::escape((string) $user['role']) ?></span>
        </div>
        <div class="panel-body">
            <?php if (isset($error)): ?>
                <div class="alert alert-error"><span class="ems-icon ems-icon-close" aria-hidden="true"></span><span><?= Security::escape((string) $error) ?></span></div>
            <?php endif; ?>
            <form method="post" action="/profile">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <div class="field">
                    <label for="prof-e">Email Address</label>
                    <input id="prof-e" type="email" name="email" class="input" required value="<?= Security::escape((string) $user['email']) ?>">
                </div>
                <div class="field">
                    <label for="prof-p">New Password (leave blank to keep current)</label>
                    <input id="prof-p" type="password" name="new_password" class="input">
                </div>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </form>
        </div>
    </div>
</div>
