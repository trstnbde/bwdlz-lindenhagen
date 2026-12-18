<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

use App\Admin\Installer;

/** @var callable $e */
/** @var array<string, string> $values */
/** @var list<string> $errors */
/** @var bool $done */
/** @var list<array{label: string, ok: bool, required: bool, hint: string}> $checks */
/** @var bool $blocked */
/** @var string $server */
/** @var list<string> $timezones */
$v = static fn (string $k): string => $values[$k] ?? '';
$field = static function (string $name, string $label, string $type = 'text', string $help = '', bool $required = true, string $extra = '') use ($e, $v): string {
    $helpId = $help !== '' ? $name . '-help' : '';

    return '<label for="' . $e($name) . '">' . $e($label) . ($required ? '' : ' <span class="muted">(optional)</span>') . '</label>'
        . '<input id="' . $e($name) . '" name="' . $e($name) . '" type="' . $e($type) . '"'
        . ($type === 'password' ? ' autocomplete="new-password"' : ' value="' . $e($v($name)) . '"')
        . ($required ? ' required' : '') . ($helpId !== '' ? ' aria-describedby="' . $e($helpId) . '"' : '') . $extra . '>'
        . ($help !== '' ? '<small class="muted" id="' . $e($helpId) . '">' . $e($help) . '</small>' : '');
};
$steps = ['Umgebung', 'Installationsschlüssel', 'Datenbank', 'Verzeichnisse und Betrieb', 'Zugang', 'Links und Abschluss'];
$step = static fn (int $n): string => '<p class="install-step__no">Schritt ' . $n . ' von ' . \count($steps) . '</p>';
$withAuth = $v('auth_user') !== '';
?>
<!doctype html>
<!-- SPDX-License-Identifier: MIT -->
<!-- Copyright (C) 2026 Torsten B. (https://github.com/trstnbde) -->
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Installation – BwDLZ Lindenhagen</title>
<link rel="icon" href="/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/css/admin.css">
<script type="module" src="/js/admin/install.js"></script>
</head>
<body>
<header class="topbar"><div class="brand"><span class="brand__mark" aria-hidden="true">🏛️</span><span>BwDLZ Lindenhagen – Installation</span></div></header>
<main id="main" class="main install">
<h1>Installation</h1>
<?php if ($done) : ?>
  <p class="flash flash--ok" role="status">
    Die Installation ist abgeschlossen.
    <?= $withAuth ? 'Die gesamte App ist zusätzlich mit dem Verzeichnisschutz gesichert (nur unter Apache wirksam).' : 'Ein zusätzlicher Verzeichnisschutz wurde nicht eingerichtet.' ?>
  </p>
  <section class="card">
    <h2>Nächste Schritte</h2>
    <ol class="install-next">
      <li>Im Verwaltungsbereich mit dem Benutzer „<?= $e(Installer::LEAD_USER) ?>“ anmelden.</li>
      <li>Unter „Läufe“ die Läufe mit Datum, Uhrzeit und Variante anlegen.</li>
      <li>Unter „IDs“ die IDs ziehen (für einen Lauf oder alle) und ausgeben.</li>
      <li>Echte Aufgaben und Schlüssel in das private Verzeichnis (<code>data/</code>) legen; bis dahin gelten die Beispielinhalte.</li>
      <li>Cronjobs einrichten: täglich <code>php app/bin/backup.php</code>, stündlich <code>php app/bin/purge.php --expired-tokens</code>.</li>
      <li>Vor dem ersten Lauf einen Probelauf anlegen und an den PCs durchspielen.</li>
    </ol>
  </section>
  <section class="card">
    <h2>Hinweise zum Webserver (<?= $e($server) ?>)</h2>
    <ul>
      <li>Das Webverzeichnis (Document Root) muss auf <code>public/</code> zeigen.</li>
      <li><strong>Apache:</strong> <code>.htaccess</code> wird ausgewertet (Weiterleitung, Sicherheits-Header, Verzeichnisschutz). Nichts weiter zu tun.</li>
      <li><strong>LiteSpeed / OpenLiteSpeed:</strong> In <code>public/.htaccess</code> zusätzlich <code>RewriteRule ^$ app.html [L]</code> eintragen; Header für statische Dateien (CSP, <code>Cache-Control: no-cache</code> für <code>sw.js</code>) im vorgeschalteten Proxy oder im vHost setzen.</li>
      <li><strong>nginx:</strong> <code>try_files $uri /index.php?$query_string;</code> für <code>/api/</code> und <code>/admin</code>, <code>index app.html</code>; Header wie in <code>public/.htaccess</code> übernehmen.</li>
    </ul>
  </section>
  <p><a class="btn btn--primary" href="/admin/login">Zur Anmeldung im Verwaltungsbereich</a></p>
<?php else : ?>
  <p class="muted">Der Assistent führt in sechs Schritten durch die Einrichtung. Die Konfiguration wird außerhalb des Programmverzeichnisses gespeichert; danach ist diese Seite gesperrt.</p>
  <ol class="install-progress" aria-label="Fortschritt" hidden>
    <?php foreach ($steps as $i => $label) : ?><li data-step="<?= $i + 1 ?>"><span class="install-progress__no"><?= $i + 1 ?></span> <span><?= $e($label) ?></span></li><?php endforeach; ?>
  </ol>
  <?php if ($errors !== []) : ?>
    <div class="flash flash--error" role="alert"><ul class="errors"><?php foreach ($errors as $err) : ?><li><?= $e($err) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <form method="post" action="/install" class="form form--wide install-form" novalidate>
    <section class="card install-step" data-step="1" aria-labelledby="s1">
      <?= $step(1) ?><h2 id="s1">Umgebung prüfen</h2>
      <ul class="checks">
        <?php foreach ($checks as $c) : ?>
          <li class="check check--<?= $c['ok'] ? 'ok' : ($c['required'] ? 'fail' : 'warn') ?>">
            <span class="check__mark" aria-hidden="true"><?= $c['ok'] ? '✓' : ($c['required'] ? '✗' : '!') ?></span>
            <span><?= $e($c['label']) ?><span class="visually-hidden"> – <?= $c['ok'] ? 'in Ordnung' : ($c['required'] ? 'fehlt, erforderlich' : 'Hinweis') ?></span>
              <?php if (!$c['ok'] && $c['hint'] !== '') : ?><br><small class="muted"><?= $e($c['hint']) ?></small><?php endif; ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($blocked) : ?>
        <p class="flash flash--error" role="alert">Mindestens eine Voraussetzung fehlt. Bitte beheben Sie sie und laden Sie die Seite neu.</p>
      <?php endif; ?>
    </section>

    <section class="card install-step" data-step="2" aria-labelledby="s2">
      <?= $step(2) ?><h2 id="s2">Installationsschlüssel</h2>
      <?= $field('token', 'Installationsschlüssel', 'text', 'Steht auf dem Server in der Datei app/install.token (per SSH oder Dateimanager lesen, z. B. cat app/install.token).', true, ' autocomplete="off" spellcheck="false"') ?>
    </section>

    <section class="card install-step" data-step="3" aria-labelledby="s3">
      <?= $step(3) ?><h2 id="s3">Datenbank (MariaDB oder MySQL)</h2>
      <p class="muted">Legen Sie vorher eine leere Datenbank mit Zeichensatz utf8mb4 und einen Benutzer mit Rechten auf diese Datenbank an.</p>
      <?= $field('db_host', 'Server') ?>
      <?= $field('db_port', 'Port', 'text', '', true, ' inputmode="numeric"') ?>
      <?= $field('db_name', 'Datenbankname') ?>
      <?= $field('db_user', 'Benutzer') ?>
      <label for="db_pass">Passwort</label>
      <input id="db_pass" name="db_pass" type="password" autocomplete="off">
      <div class="install-probe" hidden>
        <button type="button" class="btn" data-probe>Verbindung testen</button>
        <p class="install-probe__result" data-probe-db role="status"></p>
      </div>
    </section>

    <section class="card install-step" data-step="4" aria-labelledby="s4">
      <?= $step(4) ?><h2 id="s4">Verzeichnisse und Betrieb</h2>
      <?= $field('private_dir', 'Privates Verzeichnis', 'text', 'Außerhalb des Webverzeichnisses und des Programmverzeichnisses. Hier liegen Konfiguration, Inhalte und Schlüssel (data/) sowie PDFs, Sicherungen und Logs (storage/).') ?>
      <p class="install-probe__result" data-probe-dir role="status"></p>
      <label for="timezone">Zeitzone</label>
      <select id="timezone" name="timezone" required>
        <?php foreach ($timezones as $tz) : ?><option value="<?= $e($tz) ?>"<?= $tz === $v('timezone') ? ' selected' : '' ?>><?= $e($tz) ?></option><?php endforeach; ?>
      </select>
      <?= $field('allowed_ips', 'Erlaubte IP-Adressen des IT-Raums (kommagetrennt)', 'text', 'Leer lassen, wenn die Teilnehmenden-API von überall erreichbar sein soll.', false) ?>
    </section>

    <section class="card install-step" data-step="5" aria-labelledby="s5">
      <?= $step(5) ?><h2 id="s5">Zugang</h2>
      <?= $field('lead_password', 'Passwort für den Benutzer „' . Installer::LEAD_USER . '“ (mindestens 12 Zeichen)', 'password', '', true, ' minlength="12"') ?>
      <?= $field('lead_password_confirm', 'Passwort wiederholen', 'password', '', true, ' minlength="12"') ?>
      <fieldset class="install-auth">
        <legend>Verzeichnisschutz der gesamten App (optional)</legend>
        <p class="muted">Zusätzlicher Passwortschutz per HTTP Basic Auth. Er greift nur unter Apache über <code>.htaccess</code>; unter LiteSpeed oder nginx richten Sie ihn im Webserver ein. Leer lassen, wenn kein Schutz gewünscht ist.</p>
        <?= $field('auth_user', 'Benutzername', 'text', '', false) ?>
        <label for="auth_password">Passwort (mindestens 12 Zeichen) <span class="muted">(optional)</span></label>
        <input id="auth_password" name="auth_password" type="password" autocomplete="new-password">
      </fieldset>
    </section>

    <section class="card install-step" data-step="6" aria-labelledby="s6">
      <?= $step(6) ?><h2 id="s6">Links in der Fußzeile und Abschluss</h2>
      <?= $field('legal_terms_url', 'Nutzungsbedingungen (URL)', 'url', '', false) ?>
      <?= $field('legal_privacy_url', 'Datenschutzerklärung (URL)', 'url', '', false) ?>
      <?= $field('legal_imprint_url', 'Impressum (URL)', 'url', '', false) ?>
      <div class="install-summary" hidden>
        <h3>Zusammenfassung</h3>
        <dl data-summary></dl>
      </div>
      <button class="btn btn--primary"<?= $blocked ? ' disabled' : '' ?>>Installieren</button>
    </section>

    <div class="install-nav" hidden>
      <button type="button" class="btn" data-prev>Zurück</button>
      <button type="button" class="btn btn--primary" data-next>Weiter</button>
    </div>
  </form>
<?php endif; ?>
</main>
</body>
</html>
