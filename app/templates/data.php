<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;

/** @var callable $e */
/** @var callable $t */
?>
<section class="card">
  <h2><?= $e($t('data.backup_title')) ?></h2>
  <p class="muted"><?= $e($t('data.backup_help')) ?></p>
  <a class="btn btn--primary" href="/admin/data/backup"><?= $e($t('data.backup')) ?></a>
</section>
<section class="card card--danger">
  <h2><?= $e($t('data.delete_title')) ?></h2>
  <p><?= $e($t('data.delete_help')) ?></p>
  <form method="post" action="/admin/data/delete" class="form form--inline">
    <input type="hidden" name="_csrf" value="<?= $e(Auth::csrf()) ?>">
    <label for="confirm"><?= $e($t('data.confirm')) ?></label>
    <input id="confirm" name="confirm" autocomplete="off" required>
    <button class="btn btn--danger"><?= $e($t('data.delete')) ?></button>
  </form>
</section>
