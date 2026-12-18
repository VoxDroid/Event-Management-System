<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var int $code */
/** @var string $heading */
/** @var string $message */
?>
<div class="narrow-wrap">
    <div class="panel">
        <div class="panel-head">
            <h1 class="panel-title"><span class="ems-icon ems-icon-close" aria-hidden="true"></span>HTTP <?= (int) $code ?> — <?= Security::escape($heading) ?></h1>
        </div>
        <div class="panel-body">
            <p><?= Security::escape($message) ?></p>
            <a href="/" class="btn btn-primary">Return Home</a>
        </div>
    </div>
</div>
