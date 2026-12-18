<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;
use App\Infra\Clock;

/** @var callable $e */
/** @var callable $t */
/** @var list<array<string, mixed>> $users */
$csrf = Auth::csrf();
?>
<table class="table">
  <thead><tr>
    <th scope="col"><?= $e($t('col.user')) ?></th>
    <th scope="col"><?= $e($t('col.role')) ?></th>
    <th scope="col"><?= $e($t('col.created')) ?></th>
    <th scope="col"><?= $e($t('col.last_login')) ?></th>
    <th scope="col"><?= $e($t('col.actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($users as $u) : $id = (int) $u['id']; ?>
    <tr>
      <th scope="row"><?= $e($u['username']) ?></th>
      <td><?= $e($t('role.' . $u['role'])) ?></td>
      <td><?= $e(Clock::local(Clock::parseDb($u['created_at']))) ?></td>
      <td><?= $e(Clock::local(Clock::parseDb($u['last_login']))) ?></td>
      <td class="actions">
        <form method="post" action="/admin/users/<?= $id ?>/password" class="form form--inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <label class="visually-hidden" for="pw-<?= $id ?>"><?= $e($t('users.new_password', ['user' => (string) $u['username']])) ?></label>
          <input id="pw-<?= $id ?>" name="password" type="password" minlength="12" required autocomplete="new-password" placeholder="<?= $e($t('users.password_help')) ?>">
          <button class="btn btn--small"><?= $e($t('users.set_password')) ?></button>
        </form>
        <form method="post" action="/admin/users/<?= $id ?>/delete" data-confirm="<?= $e($t('users.confirm_delete', ['user' => (string) $u['username']])) ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button class="btn btn--small btn--danger"><?= $e($t('run.delete')) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<section class="card">
  <h2><?= $e($t('users.create')) ?></h2>
  <form method="post" action="/admin/users" class="form">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <label for="u-name"><?= $e($t('login.username')) ?></label>
    <input id="u-name" name="username" pattern="[A-Za-z0-9._\-]{3,64}" required autocomplete="off">
    <label for="u-pw"><?= $e($t('login.password')) ?> (<?= $e($t('users.password_help')) ?>)</label>
    <input id="u-pw" name="password" type="password" minlength="12" required autocomplete="new-password">
    <fieldset class="segmented"><legend><?= $e($t('col.role')) ?></legend>
      <label><input type="radio" name="role" value="aufsicht" checked> <?= $e($t('role.aufsicht')) ?></label>
      <label><input type="radio" name="role" value="testleitung"> <?= $e($t('role.testleitung')) ?></label>
    </fieldset>
    <button class="btn btn--primary"><?= $e($t('users.create')) ?></button>
  </form>
</section>
