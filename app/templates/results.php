<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;

/** @var callable $e */
/** @var callable $t */
/** @var list<array<string, mixed>> $rows */
/** @var list<array<string, mixed>> $runs */
/** @var string $run */
/** @var string $variant */
$query = http_build_query(array_filter(['run' => $run, 'variant' => $variant], static fn ($v) => $v !== ''));
$check = static fn (?string $c): string => $c === null ? '–' : ($c === 'match' ? $t('results.check_match') : $t('results.check_mismatch'));
$cell = static fn (?int $pct, ?int $pts, int $max): string => $pct === null
    ? '–'
    : $e($pct) . '&nbsp;%<br><small class="muted tabular">' . $e($pts) . '/' . $max . '</small>';
?>
<form method="get" action="/admin/results" class="form form--inline">
  <label for="f-run"><?= $e($t('results.filter_run')) ?></label>
  <select id="f-run" name="run">
    <option value=""><?= $e($t('all')) ?></option>
    <?php foreach ($runs as $r) : ?>
      <option value="<?= (int) $r['id'] ?>"<?= (string) $r['id'] === $run ? ' selected' : '' ?>><?= $e($t('run.label', ['run' => (int) $r['id']])) ?></option>
    <?php endforeach; ?>
  </select>
  <label for="f-variant"><?= $e($t('results.filter_variant')) ?></label>
  <select id="f-variant" name="variant">
    <option value=""><?= $e($t('all')) ?></option>
    <?php foreach (['A', 'B', 'C'] as $v) : ?>
      <option value="<?= $v ?>"<?= $variant === $v ? ' selected' : '' ?>><?= $v ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn"><?= $e($t('filter')) ?></button>
  <a class="btn" href="/admin/results.csv<?= $query !== '' ? '?' . $e($query) : '' ?>"><?= $e($t('results.csv')) ?></a>
</form>
<form method="post" action="/admin/results/recompute" class="form form--inline">
  <input type="hidden" name="_csrf" value="<?= $e(Auth::csrf()) ?>">
  <button class="btn btn--ghost"><?= $e($t('results.recompute')) ?></button>
  <?php foreach (['A', 'B', 'C'] as $v) : ?>
    <a class="btn btn--ghost" href="/admin/solution/<?= $v ?>"><?= $e($t('results.solution', ['variant' => $v])) ?></a>
  <?php endforeach; ?>
</form>
<p class="muted"><?= $e($t('results.help')) ?></p>
<?php if ($rows === []) : ?>
  <p class="card"><?= $e($t('results.empty')) ?></p>
<?php else : ?>
<table class="table" data-sortable>
  <thead><tr>
    <th scope="col"><?= $e($t('col.id')) ?></th>
    <th scope="col"><?= $e($t('col.run')) ?></th>
    <th scope="col"><?= $e($t('col.variant')) ?></th>
    <th scope="col" data-type="num">Teil 1</th>
    <th scope="col" data-type="num">Teil 2</th>
    <th scope="col" data-type="num">Teil 3</th>
    <th scope="col" data-type="num"><?= $e($t('col.total')) ?></th>
    <th scope="col"><?= $e($t('col.source')) ?></th>
    <th scope="col"><?= $e($t('col.status')) ?></th>
    <th scope="col"><?= $e($t('col.check')) ?></th>
    <th scope="col"><?= $e($t('col.actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r) : ?>
    <tr>
      <th scope="row" class="tabular"><?= $e($r['code']) ?></th>
      <td><?= $e($r['run']) ?><?= $r['rehearsal'] ? ' (' . $e($t('run.rehearsal')) . ')' : '' ?></td>
      <td><?= $e($r['variant']) ?></td>
      <td class="num"><?= $cell($r['pct1'], $r['p1'], 35) ?></td>
      <td class="num"><?= $cell($r['pct2'], $r['p2'], 40) ?></td>
      <td class="num"><?= $cell($r['pct3'], $r['p3'], 25) ?></td>
      <td class="num"><strong><?= $cell($r['pctTotal'], $r['total'], 100) ?></strong></td>
      <td><?= $e($r['source'] === null ? '–' : $t('source.' . $r['source'])) ?></td>
      <td><?= $e($t('cstatus.' . $r['status'])) ?></td>
      <td>
        <?= $e($check($r['submitCheck'])) ?>
        <?php if ($r['manualCheck'] !== null) : ?> / <?= $e($t('source.manual')) ?>: <?= $e($check($r['manualCheck'])) ?><?php endif; ?>
      </td>
      <td class="actions">
        <?php if ($r['pdfs'] > 0) : ?><a class="btn btn--small" href="/admin/pdf/<?= $e($r['code']) ?>"><?= $e($t('results.open_pdf')) ?></a><?php endif; ?>
        <a class="btn btn--small" href="/admin/manual/<?= $e($r['code']) ?>"><?= $e($t('results.manual')) ?></a>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
