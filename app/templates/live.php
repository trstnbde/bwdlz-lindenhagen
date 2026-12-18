<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

/** @var callable $e */
/** @var callable $t */
/** @var list<array<string, mixed>> $runs */
/** @var int $runId */
/** @var array<string, mixed> $data */
/** @var string $csrf */
$i18n = [
    'cstatus' => [
        'ausgegeben' => $t('cstatus.ausgegeben'), 'angemeldet' => $t('cstatus.angemeldet'),
        'in_bearbeitung' => $t('cstatus.in_bearbeitung'), 'abgeschlossen' => $t('cstatus.abgeschlossen'),
    ],
    'rstatus' => [
        'geplant' => $t('rstatus.geplant'), 'freigeschaltet' => $t('rstatus.freigeschaltet'),
        'laeuft' => $t('rstatus.laeuft'), 'beendet' => $t('rstatus.beendet'),
    ],
    'seatActive' => $t('live.seat_active'),
    'seatFree' => $t('live.seat_free'),
    'stale' => $t('live.stale'),
    'none' => $t('none'),
];
$fmt = static function (?int $s): string {
    return $s === null ? '–' : \sprintf('%d:%02d', intdiv($s, 60), $s % 60);
};
$run = $data['run'];
?>
<form method="get" action="/admin/live" class="form form--inline">
  <label for="run"><?= $e($t('live.choose')) ?></label>
  <select id="run" name="run" data-autosubmit>
    <?php foreach ($runs as $r) : ?>
      <option value="<?= (int) $r['id'] ?>"<?= (int) $r['id'] === $runId ? ' selected' : '' ?>>
        <?= $e($t('run.label', ['run' => (int) $r['id']])) ?> – <?= $e($t('rstatus.' . $r['status'])) ?><?= (int) $r['is_rehearsal'] === 1 ? ' (' . $e($t('run.rehearsal')) . ')' : '' ?>
      </option>
    <?php endforeach; ?>
  </select>
  <noscript><button class="btn"><?= $e($t('filter')) ?></button></noscript>
</form>

<?php if ($run === null) : ?>
  <p class="card"><?= $e($t('live.no_run')) ?></p>
<?php else : ?>
<section id="live" data-run="<?= (int) $run['id'] ?>" data-i18n="<?= $e(json_encode($i18n, JSON_UNESCAPED_UNICODE)) ?>">
  <div class="live__bar">
    <p>
      <strong><?= $e($t('run.label', ['run' => (int) $run['id']])) ?></strong> ·
      <?= $e($t('col.variant')) ?> <?= $e($run['variant']) ?> ·
      <span class="status status--<?= $e($run['status']) ?>" data-live="runStatus"><?= $e($t('rstatus.' . $run['status'])) ?></span> ·
      <?= $e($t('live.started')) ?>: <span data-live="startedAt"><?= $e($run['startedAt'] ?: '–') ?></span> ·
      <?= $e($t('live.server_time')) ?>: <span data-live="serverTime" class="tabular"><?= $e($data['serverTime']) ?></span>
    </p>
    <div class="actions">
      <?php if (\in_array($run['status'], ['geplant', 'freigeschaltet'], true)) : ?>
        <form method="post" action="/admin/runs/<?= (int) $run['id'] ?>/status" data-confirm="<?= $e($t('run.confirm_start', ['run' => (int) $run['id']])) ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="to" value="laeuft"><input type="hidden" name="back" value="live">
          <button class="btn btn--primary"><?= $e($t('run.start')) ?></button>
        </form>
      <?php elseif ($run['status'] === 'laeuft') : ?>
        <form method="post" action="/admin/runs/<?= (int) $run['id'] ?>/status" data-confirm="<?= $e($t('run.confirm_end', ['run' => (int) $run['id']])) ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="to" value="beendet"><input type="hidden" name="back" value="live">
          <button class="btn"><?= $e($t('run.end')) ?></button>
        </form>
      <?php endif; ?>
    </div>
    <p class="muted"><?= $e($t('live.auto')) ?></p>
  </div>
  <?php if ($data['candidates'] === []) : ?>
    <p class="card"><?= $e($t('live.no_candidates')) ?></p>
  <?php endif; ?>
  <ul class="tiles">
  <?php foreach ($data['candidates'] as $c) : ?>
    <li class="tile" data-code="<?= $e($c['code']) ?>">
      <h2 class="tile__code">ID <?= $e($c['code']) ?></h2>
      <p class="tile__status"><span data-f="status"><?= $e($t('cstatus.' . $c['status'])) ?></span> · <span data-f="seat"><?= $e($c['seat'] ? $t('live.seat_active') : $t('live.seat_free')) ?></span></p>
      <dl class="tile__grid">
        <dt><?= $e($t('live.part')) ?></dt><dd data-f="part"><?= $e($c['part'] ?? '–') ?></dd>
        <dt><?= $e($t('live.remaining')) ?></dt><dd data-f="remaining" class="tabular"><?= $e($fmt($c['remaining'])) ?></dd>
        <dt><?= $e($t('live.answered')) ?></dt><dd data-f="answered"><?= $e($c['answered']) ?> %</dd>
        <dt><?= $e($t('live.last_contact')) ?></dt><dd data-f="lastSeen"><?= $e($c['lastSeen'] ?: '–') ?></dd>
        <dt><?= $e($t('live.sync')) ?></dt><dd data-f="lastSync"><?= $e($c['lastSync'] ?: '–') ?></dd>
        <dt><?= $e($t('col.ext')) ?></dt><dd><?= $e($c['ext']) ?> %</dd>
      </dl>
      <p class="tile__warn" data-f="stale" hidden><?= $e($t('live.stale')) ?></p>
      <form method="post" action="/admin/ids/<?= $e($c['code']) ?>" data-confirm="<?= $e($t('live.confirm_reset', ['code' => $c['code']])) ?>">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="reset">
        <input type="hidden" name="back" value="live"><input type="hidden" name="run" value="<?= (int) $run['id'] ?>">
        <button class="btn btn--small"><?= $e($t('live.reset')) ?></button>
      </form>
    </li>
  <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
