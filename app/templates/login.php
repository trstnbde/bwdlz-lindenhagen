<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;

/** @var callable $e */
/** @var callable $t */
?>
<form method="post" action="/admin/login" class="card form login">
  <input type="hidden" name="_csrf" value="<?= $e(Auth::csrf()) ?>">
  <?php if (!empty($error)) : ?>
    <p class="flash flash--error" role="alert"><?= $e($error) ?></p>
  <?php endif; ?>
  <label for="username"><?= $e($t('login.username')) ?></label>
  <input id="username" name="username" autocomplete="username" required autofocus>
  <label for="password"><?= $e($t('login.password')) ?></label>
  <input id="password" name="password" type="password" autocomplete="current-password" required>
  <button type="submit" class="btn btn--primary"><?= $e($t('login.submit')) ?></button>
</form>
