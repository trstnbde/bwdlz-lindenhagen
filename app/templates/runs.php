<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;
use App\Infra\Clock;

/** @var callable $e */
/** @var callable $t */
/** @var list<array<string, mixed>> $runs */
$csrf = Auth::csrf();
$isLead = Auth::isLead();
$actions = [
    'geplant' => [['laeuft', 'run.start', 'run.confirm_start', false]],
    // runs from the previous version (separate "Freischalten" step)
    'freigeschaltet' => [['laeuft', 'run.start', 'run.confirm_start', false], ['geplant', 'run.back_to_planned', null, true]],
    'laeuft' => [['beendet', 'run.end', 'run.confirm_end', false]],
    'beendet' => [['laeuft', 'run.reopen', null, true]],
];
?>
<p class="muted"><?= $e($t('runs.help')) ?></p>
<table class="table">
  <thead><tr>
    <th scope="col"><?= $e($t('col.run')) ?></th>
    <th scope="col"><?= $e($t('col.date')) ?></th>
    <th scope="col"><?= $e($t('col.time')) ?></th>
    <th scope="col"><?= $e($t('col.variant')) ?></th>
    <th scope="col"><?= $e($t('col.status')) ?></th>
    <th scope="col"><?= $e($t('col.ids')) ?></th>
    <th scope="col"><?= $e($t('col.actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($runs as $r) :
      $start = Clock::parseDb($r['starts_at']);
      $id = (int) $r['id'];
      ?>
    <tr>
      <th scope="row">
        <?= $e($t('run.label', ['run' => $id])) ?>
        <?php if ((int) $r['is_rehearsal'] === 1) : ?>
          <span class="tag"><?= $e($t('run.rehearsal')) ?></span>
          <?php if ((float) $r['time_scale'] !== 1.0) : ?><span class="tag tag--muted"><?= $e($t('run.scale', ['scale' => rtrim(rtrim(number_format((float) $r['time_scale'], 4, ',', ''), '0'), ',')])) ?></span><?php endif; ?>
        <?php endif; ?>
      </th>
      <td><?= $e(Clock::local($start, 'd.m.Y')) ?></td>
      <td><?= $e(Clock::local($start, 'H:i')) ?></td>
      <td><?= $e($r['variant']) ?></td>
      <td><span class="status status--<?= $e($r['status']) ?>"><?= $e($t('rstatus.' . $r['status'])) ?></span></td>
      <td><?= $e($r['n']) ?></td>
      <td class="actions">
        <?php foreach ($actions[(string) $r['status']] ?? [] as [$to, $label, $confirm, $leadOnly]) :
            if ($leadOnly && !$isLead) {
                continue;
            } ?>
          <form method="post" action="/admin/runs/<?= $id ?>/status"<?= $confirm !== null ? ' data-confirm="' . $e($t($confirm, ['run' => $id])) . '"' : '' ?>>
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="to" value="<?= $e($to) ?>">
            <button class="btn <?= $to === 'laeuft' && $r['status'] !== 'beendet' ? 'btn--primary' : '' ?>"><?= $e($t($label)) ?></button>
          </form>
        <?php endforeach; ?>
        <a class="btn btn--ghost" href="/admin/live?run=<?= $id ?>"><?= $e($t('nav.live')) ?></a>
        <?php if ($isLead && $r['status'] !== 'laeuft') : ?>
          <details class="inline-edit">
            <summary class="btn btn--ghost"><?= $e($t('run.edit')) ?></summary>
            <form method="post" action="/admin/runs/<?= $id ?>/edit" class="form form--inline">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <label><?= $e($t('col.date')) ?> <input type="date" name="date" value="<?= $e($r['date']) ?>" required></label>
              <label><?= $e($t('col.time')) ?> <input type="time" name="time" value="<?= $e(Clock::local($start, 'H:i')) ?>" required></label>
              <fieldset class="segmented"><legend><?= $e($t('col.variant')) ?></legend>
                <?php foreach (['A', 'B', 'C'] as $v) : ?>
                  <label><input type="radio" name="variant" value="<?= $v ?>"<?= $r['variant'] === $v ? ' checked' : '' ?>> <?= $v ?></label>
                <?php endforeach; ?>
              </fieldset>
              <button class="btn btn--primary"><?= $e($t('save')) ?></button>
            </form>
            <form method="post" action="/admin/runs/<?= $id ?>/delete" data-confirm="<?= $e($t((int) $r['is_rehearsal'] === 1 ? 'run.confirm_delete' : 'run.confirm_delete_regular', ['run' => $id])) ?>">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <button class="btn btn--danger"><?= $e($t('run.delete')) ?></button>
            </form>
          </details>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<?php if ($isLead) : ?>
<section class="card">
  <h2><?= $e($t('run.create_title')) ?></h2>
  <p class="muted"><?= $e($t('run.create_help')) ?></p>
  <form method="post" action="/admin/runs" class="form form--inline">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <label><?= $e($t('col.date')) ?> <input type="date" name="date" required></label>
    <label><?= $e($t('col.time')) ?> <input type="time" name="time" required></label>
    <fieldset class="segmented"><legend><?= $e($t('col.variant')) ?></legend>
      <?php foreach (['A', 'B', 'C'] as $i => $v) : ?>
        <label><input type="radio" name="variant" value="<?= $v ?>"<?= $i === 0 ? ' checked' : '' ?>> <?= $v ?></label>
      <?php endforeach; ?>
    </fieldset>
    <button class="btn btn--primary"><?= $e($t('run.create')) ?></button>
  </form>
</section>
<section class="card">
  <h2><?= $e($t('run.rehearsal_title')) ?></h2>
  <p class="muted"><?= $e($t('run.rehearsal_help')) ?></p>
  <form method="post" action="/admin/rehearsal" class="form form--inline">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <fieldset class="segmented"><legend><?= $e($t('col.variant')) ?></legend>
      <?php foreach (['A', 'B', 'C'] as $i => $v) : ?>
        <label><input type="radio" name="variant" value="<?= $v ?>"<?= $i === 0 ? ' checked' : '' ?>> <?= $v ?></label>
      <?php endforeach; ?>
    </fieldset>
    <label><?= $e($t('run.rehearsal_count')) ?> <input type="number" name="count" min="1" max="10" value="5" required></label>
    <label><?= $e($t('run.rehearsal_scale')) ?> <input type="number" name="scale" min="0.01" max="1" step="0.01" value="1" required></label>
    <button class="btn btn--primary"><?= $e($t('run.rehearsal_create')) ?></button>
  </form>
</section>
<?php endif; ?>
