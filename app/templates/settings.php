<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;

/** @var callable $e */
/** @var callable $t */
/** @var array<string, string> $settings */
?>
<section class="card">
  <h2><?= $e($t('settings.legal_title')) ?></h2>
  <p class="muted"><?= $e($t('settings.legal_help')) ?></p>
  <form method="post" action="/admin/settings" class="form form--wide">
    <input type="hidden" name="_csrf" value="<?= $e(Auth::csrf()) ?>">
    <?php foreach (['legal_terms_url', 'legal_privacy_url', 'legal_imprint_url'] as $key) : ?>
      <label for="<?= $e($key) ?>"><?= $e($t('settings.' . $key)) ?></label>
      <input id="<?= $e($key) ?>" name="<?= $e($key) ?>" type="url" inputmode="url" placeholder="https://" value="<?= $e($settings[$key] ?? '') ?>">
    <?php endforeach; ?>
    <button class="btn btn--primary"><?= $e($t('save')) ?></button>
  </form>
</section>
