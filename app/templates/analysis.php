<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Content\ContentRepository;

/** @var callable $e */
/** @var callable $t */
/** @var array<string, mixed> $data */
/** @var string $variant */
$pct = static fn (int $a, int $n): string => $n === 0 ? '–' : number_format(100 * $a / $n, 0, ',', '.') . ' %';
?>
<form method="get" action="/admin/analysis" class="form form--inline">
  <fieldset class="segmented"><legend><?= $e($t('col.variant')) ?></legend>
    <?php foreach (['A', 'B', 'C'] as $v) : ?>
      <label><input type="radio" name="variant" value="<?= $v ?>"<?= $variant === $v ? ' checked' : '' ?> data-autosubmit> <?= $v ?></label>
    <?php endforeach; ?>
  </fieldset>
  <noscript><button class="btn"><?= $e($t('filter')) ?></button></noscript>
</form>
<p class="muted"><?= $e($t('analysis.help')) ?> <?= $e($t('analysis.n', ['n' => $data['n']])) ?> (<?= $e($t('analysis.sources', ['online' => $data['nOnline'], 'manual' => $data['nManual']])) ?>)</p>
<table class="table">
  <thead><tr>
    <th scope="col"><?= $e($t('col.item')) ?></th>
    <th scope="col"><?= $e($t('col.field')) ?></th>
    <th scope="col" class="num"><?= $e($t('col.points')) ?></th>
    <th scope="col" class="num"><?= $e($t('col.rate')) ?></th>
    <th scope="col" class="num"><?= $e($t('col.mean')) ?></th>
    <th scope="col" class="num"><?= $e($t('col.empty')) ?></th>
    <th scope="col"><?= $e($t('col.options')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($data['stats'] as $item => $fields) : ?>
    <?php foreach ($fields as $field => $s) : ?>
    <tr>
      <th scope="row"><?= $e($item) ?></th>
      <td><?= $e(ContentRepository::fieldLabel($data['content'], (string) $item, (string) $field)) ?></td>
      <td class="num"><?= $e($s['max']) ?></td>
      <td class="num"><?= $e($pct($s['full'], $s['n'])) ?></td>
      <td class="num"><?= $e($s['n'] === 0 ? '–' : number_format($s['points'] / $s['n'], 2, ',', '.')) ?></td>
      <td class="num"><?= $e($s['empty']) ?></td>
      <td>
        <ul class="bars">
        <?php foreach ($s['options'] as $o) : ?>
          <li><span class="bars__label"><?= $e($o['label']) ?></span> <span class="tabular"><?= $e($o['count']) ?> (<?= $e($pct($o['count'], $s['n'])) ?>)</span></li>
        <?php endforeach; ?>
        </ul>
      </td>
    </tr>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </tbody>
</table>
