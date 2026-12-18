<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var string $mode */
/** @var string $csrfToken */
?>
<div class="narrow-wrap">
    <div class="panel">
        <div class="panel-head">
            <h1 class="panel-title">
                <span class="ems-icon ems-icon-login" aria-hidden="true"></span>
                <?= $mode === 'register' ? 'Create EMS Account' : ($mode === 'recover' ? 'Account Recovery' : 'Sign In to EMS') ?>
            </h1>
        </div>
        <div class="panel-body">
            <?php if (isset($error)): ?>
                <div class="alert alert-error" role="alert"><span class="ems-icon ems-icon-close" aria-hidden="true"></span><span><?= Security::escape((string) $error) ?></span></div>
            <?php endif; ?>
            <?php if (isset($notice)): ?>
                <div class="alert alert-success" role="status"><span class="ems-icon ems-icon-check" aria-hidden="true"></span><span><?= Security::escape((string) $notice) ?></span></div>
            <?php endif; ?>

            <?php if ($mode === 'login'): ?>
                <form method="post" action="/login">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <div class="field">
                        <label for="login-id">Username or Email</label>
                        <input id="login-id" name="identifier" class="input" required autocomplete="username">
                    </div>
                    <div class="field">
                        <label for="login-pw">Password</label>
                        <input id="login-pw" type="password" name="password" class="input" required autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn btn-primary">Sign In</button>
                </form>
                <p class="page-sub"><a href="/register">Register new account</a> &middot; <a href="/recover">Recover password</a></p>
            <?php elseif ($mode === 'register'): ?>
                <form method="post" action="/register">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <div class="field">
                        <label for="reg-u">Username</label>
                        <input id="reg-u" name="username" autocomplete="username" class="input" required>
                    </div>
                    <div class="field">
                        <label for="reg-e">Email</label>
                        <input id="reg-e" type="email" name="email" autocomplete="email" class="input" required>
                    </div>
                    <div class="field">
                        <label for="reg-p">Password (8+ chars, letters &amp; numbers)</label>
                        <input id="reg-p" type="password" name="password" class="input" required autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-primary">Create Account</button>
                </form>
                <p class="page-sub">Already registered? <a href="/login">Sign in</a></p>
            <?php else: ?>
                <form method="post" action="/recover">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <div class="field">
                        <label for="rec-e">Request Token by Email</label>
                        <input id="rec-e" type="email" name="email" autocomplete="email" class="input" required>
                    </div>
                    <button type="submit" class="btn">Generate Recovery Token</button>
                </form>
                <form method="post" action="/recover">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <div class="field">
                        <label for="rec-t">Recovery Token</label>
                        <input id="rec-t" name="reset_token" class="input" autocomplete="off" required>
                    </div>
                    <div class="field">
                        <label for="rec-p">New Password</label>
                        <input id="rec-p" type="password" name="new_password" class="input" required autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-primary">Reset Password</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
