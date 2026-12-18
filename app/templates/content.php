<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

/** @var callable $e */
/** @var callable $t */
/** @var list<array<string, mixed>> $status */
?>
<p><?= $e($t('content.dir')) ?>: <code><?= $e($status[0]['dir'] ?? '') ?></code></p>
<table class="table">
  <thead><tr>
    <th scope="col"><?= $e($t('col.variant')) ?></th>
    <th scope="col"><?= $e($t('content.file_content')) ?></th>
    <th scope="col"><?= $e($t('content.file_key')) ?></th>
    <th scope="col"><?= $e($t('col.details')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($status as $s) : ?>
    <tr>
      <th scope="row"><?= $e($s['variant']) ?></th>
      <td><span class="status status--<?= $e($s['content']) ?>"><?= $e($t('content.' . $s['content'])) ?></span></td>
      <td><span class="status status--<?= $e($s['key']) ?>"><?= $e($t('content.' . $s['key'])) ?></span></td>
      <td>
        <?php if ($s['errors'] !== []) : ?>
          <ul class="errors"><?php foreach ($s['errors'] as $err) : ?><li><?= $e($err) ?></li><?php endforeach; ?></ul>
        <?php else : ?>–<?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
