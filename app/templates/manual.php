<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;
use App\Content\ContentRepository;
use App\Content\Schema;

/** @var callable $e */
/** @var callable $t */
/** @var string $code */
/** @var string $variant */
/** @var array<string, mixed> $content */
/** @var array<string, array<string, mixed>> $answers stored hand answers */
/** @var array<string, mixed>|null $candidate */
/** @var string $handcode code as entered */
/** @var array<string, array<string, mixed>>|null $preview decoded answers (after "Code prüfen") */
/** @var string|null $codeError */
$csrf = Auth::csrf();

/**
 * Read-only table of all answer fields with their answer texts.
 *
 * @param array<string, array<string, mixed>> $list
 */
$table = static function (array $list) use ($e, $t, $content): string {
    $html = '<table class="table manual__table"><thead><tr><th scope="col">' . $e($t('col.item')) . '</th><th scope="col">'
        . $e($t('col.field')) . '</th><th scope="col">' . $e($t('col.answer')) . '</th></tr></thead><tbody>';
    foreach (Schema::hashFields() as $item => $fields) {
        foreach ($fields as $field) {
            $v = $list[$item][$field] ?? null;
            $values = \is_array($v) ? $v : ($v === null || $v === '' ? [] : [$v]);
            $text = $values === []
                ? '<span class="muted">' . $e($t('manual.no_answer')) . '</span>'
                : $e(implode(', ', array_map(static fn ($x): string => ContentRepository::label($content, $item, $field, (string) $x), $values)));
            $html .= '<tr><th scope="row" class="tabular">' . $e($item) . '</th><td>' . $e(ContentRepository::fieldLabel($content, $item, $field)) . '</td><td>' . $text . '</td></tr>';
        }
    }

    return $html . '</tbody></table>';
};
?>
<h2><?= $e($t('manual.title', ['code' => $code, 'variant' => $variant])) ?></h2>
<p class="muted"><?= $e($t('manual.help')) ?></p>
<?php if ($candidate !== null && $candidate['manual_hash'] !== null) : ?>
  <p class="card">
    <?= $e($t('manual.hash_manual')) ?>: <code><?= $e($candidate['manual_hash']) ?></code><br>
    <?= $e($t('manual.hash_server')) ?>: <code><?= $e($candidate['server_hash'] ?? '–') ?></code><br>
    <?php if ($candidate['server_hash'] !== null) : ?>
      <strong><?= $e($candidate['manual_hash'] === $candidate['server_hash'] ? $t('manual.hash_match') : $t('manual.hash_mismatch')) ?></strong>
    <?php endif; ?>
  </p>
<?php endif; ?>

<section class="card">
  <form method="post" action="/admin/manual/<?= $e($code) ?>/check" class="form">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <label for="handcode"><?= $e($t('manual.code')) ?></label>
    <input id="handcode" name="handcode" class="input--code" value="<?= $e($handcode) ?>" autocomplete="off" autocapitalize="off" spellcheck="false" required
      <?= $codeError !== null ? 'aria-invalid="true" aria-describedby="handcode-error"' : '' ?>>
    <?php if ($codeError !== null) : ?>
      <p id="handcode-error" class="flash flash--error" role="alert"><?= $e($codeError) ?></p>
    <?php endif; ?>
    <button class="btn btn--primary"><?= $e($t('manual.check')) ?></button>
  </form>
</section>

<?php if ($preview !== null) : ?>
  <section class="card">
    <h3><?= $e($t('manual.preview')) ?></h3>
    <p class="flash flash--ok" role="status"><?= $e($t('manual.preview_ok', ['code' => $code, 'variant' => $variant])) ?></p>
    <?= $table($preview) ?>
    <form method="post" action="/admin/manual/<?= $e($code) ?>">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="handcode" value="<?= $e($handcode) ?>">
      <button class="btn btn--primary"><?= $e($t('manual.save')) ?></button>
    </form>
  </section>
<?php endif; ?>

<section class="card">
  <h3><?= $e($t('manual.stored')) ?></h3>
  <?php if ($answers === []) : ?>
    <p class="muted"><?= $e($t('manual.none')) ?></p>
  <?php else : ?>
    <?= $table($answers) ?>
  <?php endif; ?>
</section>
