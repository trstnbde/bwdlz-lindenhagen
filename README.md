# BwDLZ Lindenhagen – Praktische Übung

[English version](README.en.md) · Lizenz: [MIT](LICENSE) · Version 1.0.0

Webanwendung für den praktischen Teil eines Auswahlverfahrens für Auszubildende
(Verwaltungsfachangestellte). Die Teilnehmenden bearbeiten an PCs eine 30-minütige Übung in einer
fiktiven Behörde, dem „BwDLZ Lindenhagen“. Die Testleitung steuert die Läufe in einem
Verwaltungsbereich und wertet die Ergebnisse aus.

> **Fiktion:** Das BwDLZ Lindenhagen ist frei erfunden. Die Anwendung verwendet keine
> Hoheitszeichen und keine Logos realer Behörden oder Unternehmen. Die Beispielaufgaben in
> `data/sample/` sind Vorlagen; echte Aufgaben und Lösungsschlüssel gehören nicht ins Repository.

![Geführtes Tutorial vor Teil 1](docs/screenshots/tutorial.png)

## Funktionen

**Teilnehmenden-App (Progressive Web App)**

- Drei Teile mit festen Zeitfenstern im Layout „Arbeitsplatz“:
  1. **Postkorb** – zehn Eingänge nach Dringlichkeit, Zuständigkeit und nächstem Schritt einordnen;
     eine neue Nachricht geht während der Bearbeitung ein.
  2. **Antragsbearbeitung** – fünf Anträge auf Fahrkostenerstattung nach einer Richtlinie entscheiden.
  3. **Angebotsvergleich** – fünf Fragen zu vier Angeboten, mit Taschenrechner.
- **Geführtes Tutorial** vor jedem Teil: Sprechblasen am echten Bedienelement, kleine Aufgaben am
  Beispiel, überspringbar und wiederholbar; nach höchstens zwei Minuten beginnt der Teil.
- Nur geschlossene Antwortformate (große Auswahlknöpfe, Mehrfachauswahl, wo vorgesehen).
- Jede Antwort wird sofort lokal gespeichert und übertragen, sobald eine Verbindung besteht;
  ein Netzausfall unterbricht die Übung nicht. Die Serverzeit ist maßgeblich.
- **Antwortprotokoll als PDF**, im Browser erzeugt, mit Prüfsumme (SHA-256) und einem
  **Code für die Handauswertung** (30 Zeichen, mit Prüfsumme).
- **Notfall- und Audit-Modus** (ID 999): vollständig ohne Server; der Audit-Lauf hat keine
  Zeitvorgabe.
- Keine Punkte und keine richtigen Antworten für Teilnehmende; keine Namen, nur dreistellige IDs.
- Barrierefreiheit nach WCAG 2.1 AA (Tastatur, Fokus, Ansagen), optimiert für 1920 × 1080,
  bedienbar ab 768 px Breite.

| Teil 1 – Postkorb | Teil 2 – Antragsbearbeitung | Teil 3 – Angebotsvergleich |
| --- | --- | --- |
| ![Teil 1](docs/screenshots/teil1-postkorb.png) | ![Teil 2](docs/screenshots/teil2-antrag.png) | ![Teil 3](docs/screenshots/teil3-vergleich.png) |

**Verwaltungsbereich**

- Läufe mit Datum, Uhrzeit und Variante (A/B/C); ein Schritt „Lauf starten“; Probeläufe mit
  verkürzter Zeit.
- IDs ziehen (für einen Lauf oder alle), Zeitverlängerung je ID, Platz zurücksetzen.
- Live-Status aller Plätze, Ergebnisse mit CSV-Export, Itemanalyse (einschließlich
  Handauswertungen), druckbarer Lösungsbogen.
- **Handauswertung per Code** aus dem Antwort-PDF, mit Vorschau und Prüfsummenkontrolle.
- Rollen Testleitung und Aufsicht, Audit-Log, Sicherung und Löschung aller Teilnahmedaten.

## Voraussetzungen

- PHP 8.2 oder neuer mit `pdo_mysql`, `json`, `mbstring`, `openssl` (empfohlen: `sodium`, `apcu`,
  `fileinfo`)
- MariaDB 10.6+ oder MySQL 8.0+ (Zeichensatz `utf8mb4`)
- Apache (auch Shared Hosting), LiteSpeed/OpenLiteSpeed oder nginx; HTTPS
- Auf dem Server weder Composer noch Node.js nötig (Release-Paket)

## Installation

1. Das Release-Paket `bwdlz-lindenhagen-<version>.zip` von der
   [Release-Seite](https://github.com/trstnbde/bwdlz-lindenhagen/releases) laden und mit
   `SHA256SUMS` prüfen.
2. Auf den Server entpacken und das **Webverzeichnis (Document Root) auf `public/`** setzen.
3. Eine leere Datenbank mit Benutzer anlegen.
4. `https://<ihr-host>/install` öffnen. Der Assistent führt in sechs Schritten durch Umgebungsprüfung,
   Installationsschlüssel (Datei `app/install.token`), Datenbank (mit Verbindungstest),
   privates Verzeichnis, Zugang und Links. Danach ist `/install` gesperrt.

Alternativ per Kommandozeile: `php app/bin/install.php`.

![Installations-Assistent](docs/screenshots/installer.png)

**Webserver:**

- *Apache:* `.htaccess` regelt alles (Weiterleitung, Sicherheits-Header, optionaler Verzeichnisschutz).
- *LiteSpeed/OpenLiteSpeed:* zusätzlich `RewriteRule ^$ app.html [L]` in `public/.htaccess`;
  Header für statische Dateien (CSP, `Cache-Control: no-cache` für `sw.js`) im vHost oder Proxy.
- *nginx:* `index app.html;` sowie `/api/` und `/admin` per
  `try_files $uri /index.php?$query_string;`; Header wie in `public/.htaccess`.

**Betrieb:** Cronjobs `php app/bin/backup.php` (täglich) und
`php app/bin/purge.php --expired-tokens` (stündlich). `php app/bin/check-env.php` prüft die
Einrichtung. Updates: neues Paket entpacken (ohne `app/config.php` und das private Verzeichnis zu
überschreiben), `php app/bin/migrate.php` ausführen.

## Inhalte und Lösungsschlüssel

- Aufgaben je Variante: `content.<A|B|C>.json` (öffentlich, wird an die App ausgeliefert),
  Schlüssel: `key.<A|B|C>.json` (nur auf dem Server).
- Beide liegen im **privaten Verzeichnis** außerhalb des Webverzeichnisses (`DATA_DIR`). Der
  Installer kopiert die Beispielinhalte aus `data/sample/` dorthin; ersetzen Sie sie durch Ihre
  eigenen Aufgaben.
- Beim Laden werden Inhalt und Schlüssel geprüft (u. a. Schlüssel = 100 Punkte). Fehler zeigt der
  Verwaltungsbereich unter „Inhalte“.
- `php app/bin/check-leak.php` stellt sicher, dass kein Schlüssel in ausgelieferte Dateien gelangt.

## Entwicklung

```bash
composer install
php app/bin/install.php                 # oder /install im Browser
php -S localhost:8080 -t public public/index.php
composer test                           # PHPUnit
composer analyse                        # PHPStan (Level 8)
composer cs                             # PHP CS Fixer (PSR-12)
npm install && npm run unit             # JS-Unit-Tests
npx playwright test                     # E2E (die meisten Tests ohne Server)
php -d extension=zip tools/build-release.php   # Release-Paket nach dist/
```

Architektur: eigener schlanker PHP-Front-Controller (ohne Framework), MariaDB über PDO, PWA in
Vanilla JavaScript als ES-Module ohne Build-Schritt, Service Worker, PDF mit pdf-lib im Browser.
Leitfaden für Beiträge und Konventionen: [CLAUDE.md](CLAUDE.md).

## Sicherheit

Schwachstellen bitte vertraulich melden, siehe [SECURITY.md](SECURITY.md).

## Lizenz

[MIT](LICENSE) © 2026 Torsten B. Mitgelieferte Bibliotheken und Schriften stehen unter eigenen
Lizenzen, siehe [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
