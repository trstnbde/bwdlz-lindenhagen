<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Content\ContentRepository;
use App\Content\Schema;

/** @var callable $e */
/** @var callable $t */
/** @var string $variant */
/** @var array<string, mixed> $content */
/** @var array<string, mixed> $key */
$sum = ['1' => 0, '2' => 0, '3' => 0];
?>
<div class="solution">
  <p class="solution__head"><strong><?= $e($t('solution.title', ['variant' => $variant])) ?></strong> · <?= $e($t('solution.confidential')) ?></p>
  <p><button type="button" class="btn no-print" data-print><?= $e($t('print')) ?></button></p>
  <p><?= $e($t('solution.late_target', ['target' => (string) ($key['late']['target'] ?? '')])) ?></p>
  <table class="table table--print">
    <thead><tr>
      <th scope="col"><?= $e($t('col.item')) ?></th>
      <th scope="col"><?= $e($t('col.field')) ?></th>
      <th scope="col"><?= $e($t('col.correct')) ?></th>
      <th scope="col" class="num"><?= $e($t('col.points')) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach (Schema::answerFields() as $item => $fields) : ?>
      <?php foreach ($fields as $field) :
          $spec = $key['items'][$item][$field];
          $sum[(string) Schema::partOf($item)] += (int) $spec['points'];
          $labels = [];
          foreach ((array) ($spec['correct'] ?? []) as $v) {
              $labels[] = ContentRepository::label($content, $item, $field, (string) $v);
          }
          foreach ((array) ($spec['scores'] ?? []) as $v => $p) {
              $labels[] = ContentRepository::label($content, $item, $field, (string) $v) . ' (' . (int) $p . ')';
          }
          ?>
        <tr>
          <th scope="row"><?= $e($item) ?></th>
          <td><?= $e(ContentRepository::fieldLabel($content, $item, $field)) ?></td>
          <td>
            <?php $subset = ($spec['type'] ?? null) === 'subset'; $multi = Schema::isMulti($item, $field) && !$subset; ?>
            <?= $e(implode($multi ? ' + ' : ' / ', $labels)) ?>
            <?php if ($multi) : ?><br><small><?= $e($t('solution.multi', ['points' => (int) $spec['points'], 'one' => (int) ($spec['oneError'] ?? 0)])) ?></small><?php endif; ?>
            <?php if ($subset) : ?><br><small><?= $e($t('solution.subset', ['points' => (int) $spec['points']])) ?></small><?php endif; ?>
          </td>
          <td class="num"><?= $e($spec['points']) ?></td>
        </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
      <?php foreach ($sum as $part => $pts) : ?>
        <tr><th scope="row" colspan="3"><?= $e($t('solution.sum')) ?> <?= $e($t('part.title', ['part' => (string) $part])) ?></th><td class="num"><?= $e($pts) ?></td></tr>
      <?php endforeach; ?>
      <tr><th scope="row" colspan="3"><?= $e($t('col.total')) ?></th><td class="num"><strong><?= $e(array_sum($sum)) ?></strong></td></tr>
    </tfoot>
  </table>
</div>
