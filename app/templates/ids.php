<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;
use App\Infra\Clock;

/** @var callable $e */
/** @var callable $t */
/** @var list<array<string, mixed>> $candidates */
/** @var list<array<string, mixed>> $runs */
$csrf = Auth::csrf();
$isLead = Auth::isLead();
?>
<?php if ($isLead) : ?>
<section class="card">
  <h2><?= $e($t('ids.draw_title')) ?></h2>
  <p class="muted"><?= $e($t('ids.draw_help')) ?></p>
  <form method="post" action="/admin/ids/draw" class="form form--inline">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <label for="draw-run"><?= $e($t('ids.draw_run')) ?></label>
    <select id="draw-run" name="run">
      <option value="all"><?= $e($t('ids.draw_all')) ?></option>
      <?php foreach ($runs as $r) :
          if ((int) $r['is_rehearsal'] === 1) {
              continue;
          }
          $start = Clock::parseDb($r['starts_at']); ?>
        <option value="<?= (int) $r['id'] ?>"><?= $e($t('ids.draw_run_option', ['run' => (int) $r['id'], 'date' => $start !== null ? Clock::local($start, 'd.m.Y') : '', 'time' => $start !== null ? Clock::local($start, 'H:i') : '', 'variant' => $r['variant'], 'n' => (int) $r['n']])) ?></option>
      <?php endforeach; ?>
    </select>
    <label><?= $e($t('ids.per_run')) ?> <input type="number" name="per_run" value="5" min="1" max="10" required></label>
    <button class="btn btn--primary"><?= $e($t('ids.draw')) ?></button>
  </form>
</section>
<?php endif; ?>

<h2><?= $e($t('ids.list')) ?></h2>
<?php if ($candidates === []) : ?>
  <p class="card"><?= $e($t('ids.empty')) ?></p>
<?php else : ?>
<table class="table" data-sortable>
  <thead><tr>
    <th scope="col"><?= $e($t('col.id')) ?></th>
    <th scope="col"><?= $e($t('col.run')) ?></th>
    <th scope="col"><?= $e($t('col.variant')) ?></th>
    <th scope="col"><?= $e($t('col.status')) ?></th>
    <th scope="col"><?= $e($t('col.seat')) ?></th>
    <th scope="col"><?= $e($t('col.ext')) ?></th>
    <th scope="col"><?= $e($t('col.locked')) ?></th>
    <th scope="col"><?= $e($t('col.actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($candidates as $c) : $code = (string) $c['code']; ?>
    <tr>
      <th scope="row" class="tabular"><?= $e($code) ?></th>
      <td><?= $e($c['run_id']) ?><?= (int) ($c['is_rehearsal'] ?? 0) === 1 ? ' (' . $e($t('run.rehearsal')) . ')' : '' ?></td>
      <td><?= $e($c['variant'] ?? '') ?></td>
      <td><?= $e($t('cstatus.' . $c['status'])) ?></td>
      <td><?= $e((int) $c['seat'] > 0 ? $t('live.seat_active') : $t('live.seat_free')) ?></td>
      <td>
        <form method="post" action="/admin/ids/<?= $e($code) ?>" class="form form--inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="ext">
          <label class="visually-hidden" for="ext-<?= $e($code) ?>"><?= $e($t('col.ext')) ?> <?= $e($code) ?></label>
          <input id="ext-<?= $e($code) ?>" type="number" name="ext" value="<?= (int) $c['time_ext_pct'] ?>" min="0" max="200" step="5" class="input--narrow"> %
          <button class="btn btn--small"><?= $e($t('save')) ?></button>
        </form>
      </td>
      <td><?= $e((int) $c['locked'] === 1 ? $t('yes') : $t('no')) ?></td>
      <td class="actions">
        <form method="post" action="/admin/ids/<?= $e($code) ?>" data-confirm="<?= $e($t('live.confirm_reset', ['code' => $code])) ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="reset">
          <button class="btn btn--small"><?= $e($t('live.reset')) ?></button>
        </form>
        <?php if ($isLead) : ?>
          <form method="post" action="/admin/ids/<?= $e($code) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="<?= (int) $c['locked'] === 1 ? 'unlock' : 'lock' ?>">
            <button class="btn btn--small"><?= $e((int) $c['locked'] === 1 ? $t('ids.unlock') : $t('ids.lock')) ?></button>
          </form>
          <form method="post" action="/admin/ids/<?= $e($code) ?>" class="form form--inline">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="run">
            <label class="visually-hidden" for="run-<?= $e($code) ?>"><?= $e($t('col.run')) ?> <?= $e($code) ?></label>
            <select id="run-<?= $e($code) ?>" name="run_id">
              <?php foreach ($runs as $r) : ?>
                <option value="<?= (int) $r['id'] ?>"<?= (int) $r['id'] === (int) $c['run_id'] ? ' selected' : '' ?>><?= $e($t('run.label', ['run' => (int) $r['id']])) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn--small"><?= $e($t('save')) ?></button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
