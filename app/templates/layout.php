<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Auth;

/** @var callable $e */
/** @var callable $t */
/** @var string $title */
/** @var string $content */
$user = Auth::user();
$isLead = Auth::isLead();
$bare = !empty($bare);
$print = !empty($print);
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$nav = [
    ['/admin/runs', 'nav.runs', false],
    ['/admin/live', 'nav.live', false],
    ['/admin/ids', 'nav.ids', false],
    ['/admin/results', 'nav.results', true],
    ['/admin/analysis', 'nav.analysis', true],
    ['/admin/content', 'nav.content', true],
    ['/admin/data', 'nav.data', true],
    ['/admin/users', 'nav.users', true],
    ['/admin/audit', 'nav.audit', true],
    ['/admin/settings', 'nav.settings', true],
    ['/admin/account', 'nav.account', false],
];
?>
<!doctype html>
<!-- SPDX-License-Identifier: MIT -->
<!-- Copyright (C) 2026 Torsten B. (https://github.com/trstnbde) -->
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $e($title) ?> – <?= $e($t('app.agency')) ?></title>
<link rel="icon" href="/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/css/admin.css">
<script type="module" src="/js/admin/admin.js"></script>
</head>
<body class="<?= $print ? 'is-print' : '' ?>">
<a class="skip" href="#main"><?= $e($t('skip')) ?></a>
<header class="topbar">
  <div class="brand"><span class="brand__mark" aria-hidden="true">🏛️</span><span><?= $e($t('app.agency')) ?> – <?= $e($t('app.name')) ?></span></div>
  <?php if ($user !== null && !$bare) : ?>
  <form method="post" action="/admin/logout" class="topbar__logout">
    <input type="hidden" name="_csrf" value="<?= $e(Auth::csrf()) ?>">
    <span class="muted"><?= $e($t('footer.user', ['user' => (string) $user['username'], 'role' => $t('role.' . $user['role'])])) ?></span>
    <button type="submit" class="btn btn--ghost"><?= $e($t('nav.logout')) ?></button>
  </form>
  <?php endif; ?>
</header>
<?php if ($user !== null && !$bare) : ?>
<nav class="nav" aria-label="<?= $e($t('nav.main')) ?>">
  <ul>
  <?php foreach ($nav as [$href, $key, $leadOnly]) : ?>
    <?php if ($leadOnly && !$isLead) {
        continue;
    } ?>
    <li><a href="<?= $e($href) ?>"<?= str_starts_with($path, $href) ? ' aria-current="page"' : '' ?>><?= $e($t($key)) ?></a></li>
  <?php endforeach; ?>
  </ul>
</nav>
<?php endif; ?>
<main id="main" class="main">
  <h1><?= $e($title) ?></h1>
  <?php if (!empty($flash) && is_array($flash)) : ?>
    <p class="flash flash--<?= $e($flash['type']) ?>" role="status"><?= $e($flash['message']) ?></p>
  <?php endif; ?>
  <?= $content ?>
</main>
<footer class="footer">
  <span><?= $e($t('footer.version', ['version' => \App\Version::VERSION])) ?></span> ·
  <span><?= $e($t('footer.license')) ?></span> ·
  <a href="<?= $e(\App\Version::SOURCE) ?>" rel="noopener noreferrer"><?= $e($t('footer.source')) ?></a> ·
  <span>© 2026 Torsten B.</span>
</footer>
</body>
</html>
