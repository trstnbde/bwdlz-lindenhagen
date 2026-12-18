<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;

/** @var callable $e */
/** @var callable $t */
?>
<section class="card">
  <h2><?= $e($t('account.title')) ?></h2>
  <form method="post" action="/admin/account/password" class="form">
    <input type="hidden" name="_csrf" value="<?= $e(Auth::csrf()) ?>">
    <label for="pw-old"><?= $e($t('account.old')) ?></label>
    <input id="pw-old" name="old" type="password" required autocomplete="current-password">
    <label for="pw-new"><?= $e($t('account.new')) ?></label>
    <input id="pw-new" name="new" type="password" minlength="12" required autocomplete="new-password">
    <button class="btn btn--primary"><?= $e($t('save')) ?></button>
  </form>
</section>
