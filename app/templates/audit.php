<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Infra\Clock;

/** @var callable $e */
/** @var callable $t */
/** @var list<array<string, mixed>> $entries */
?>
<?php if ($entries === []) : ?>
  <p class="card"><?= $e($t('audit.empty')) ?></p>
<?php else : ?>
<table class="table">
  <thead><tr>
    <th scope="col"><?= $e($t('col.when')) ?></th>
    <th scope="col"><?= $e($t('col.user')) ?></th>
    <th scope="col"><?= $e($t('col.action')) ?></th>
    <th scope="col"><?= $e($t('col.details')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($entries as $a) : ?>
    <tr>
      <td class="tabular"><?= $e(Clock::local(Clock::parseDb($a['created_at']), 'd.m.Y H:i:s')) ?></td>
      <td><?= $e($a['username'] ?? '–') ?></td>
      <th scope="row"><?= $e($a['action']) ?></th>
      <td><code class="wrap"><?= $e($a['payload']) ?></code></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
