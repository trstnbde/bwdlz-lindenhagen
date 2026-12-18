# BwDLZ Lindenhagen – Practical Exercise

[Deutsche Fassung](README.md) · License: [MIT](LICENSE) · Version 1.0.0

Web application for the practical part of a selection procedure for trainees in German public
administration (*Verwaltungsfachangestellte*). Participants work through a 30-minute exercise on PCs,
set in a fictitious authority, the "BwDLZ Lindenhagen". The test lead controls the runs in an admin
backend and evaluates the results. The user interface is in German.

> **Fiction:** The BwDLZ Lindenhagen is entirely made up. The application uses no national emblems
> and no logos of real authorities or companies. The sample tasks in `data/sample/` are templates;
> real tasks and solution keys do not belong in the repository.

![Guided tutorial before part 1](docs/screenshots/tutorial.png)

## Features

**Participant app (Progressive Web App)**

- Three timed parts in a workplace layout:
  1. **In-tray** – classify ten messages by urgency, responsible unit and next step; a new message
     arrives while working.
  2. **Application processing** – decide five travel expense applications according to a guideline.
  3. **Comparison of offers** – five questions about four offers, with a calculator.
- **Guided tutorial** before every part: step cards on the real controls, small tasks on an
  example, skippable and repeatable; the part starts after at most two minutes.
- Closed answer formats only (large choice buttons, multiple choice where intended).
- Every answer is saved locally at once and sent as soon as a connection exists; a network failure
  does not interrupt the exercise. The server clock is authoritative.
- **Answer protocol as PDF**, generated in the browser, with a checksum (SHA-256) and a
  **hand-evaluation code** (30 characters, with checksum).
- **Emergency and audit mode** (ID 999): runs completely without the server; the audit run has no
  time limit.
- No points and no correct answers for participants; no names, only three-digit IDs.
- Accessibility according to WCAG 2.1 AA (keyboard, focus, announcements), optimised for
  1920 × 1080, usable from 768 px width.

| Part 1 – In-tray | Part 2 – Applications | Part 3 – Offers |
| --- | --- | --- |
| ![Part 1](docs/screenshots/teil1-postkorb.png) | ![Part 2](docs/screenshots/teil2-antrag.png) | ![Part 3](docs/screenshots/teil3-vergleich.png) |

**Admin backend**

- Runs with date, time and variant (A/B/C); a single "start run" step; rehearsal runs with
  shortened time.
- Draw IDs (for one run or all), time extension per ID, seat reset.
- Live status of all seats, results with CSV export, item analysis (including hand evaluations),
  printable solution sheet.
- **Hand evaluation by code** from the answer PDF, with preview and checksum validation.
- Roles test lead and supervisor, audit log, backup and deletion of all participant data.

## Requirements

- PHP 8.2 or newer with `pdo_mysql`, `json`, `mbstring`, `openssl` (recommended: `sodium`, `apcu`,
  `fileinfo`)
- MariaDB 10.6+ or MySQL 8.0+ (character set `utf8mb4`)
- Apache (shared hosting works), LiteSpeed/OpenLiteSpeed or nginx; HTTPS
- Neither Composer nor Node.js on the server (release package)

## Installation

1. Download `bwdlz-lindenhagen-<version>.zip` from the
   [releases page](https://github.com/trstnbde/bwdlz-lindenhagen/releases) and verify it against
   `SHA256SUMS`.
2. Unpack it on the server and point the **document root to `public/`**.
3. Create an empty database and a user.
4. Open `https://<your-host>/install`. The six-step assistant covers the environment check, the
   installation key (file `app/install.token`), the database (with a connection test), the private
   directory, access and links. Afterwards `/install` is locked.

Command line alternative: `php app/bin/install.php`.

![Installation assistant](docs/screenshots/installer.png)

**Web server:**

- *Apache:* `.htaccess` handles everything (rewrites, security headers, optional password protection).
- *LiteSpeed/OpenLiteSpeed:* additionally `RewriteRule ^$ app.html [L]` in `public/.htaccess`;
  headers for static files (CSP, `Cache-Control: no-cache` for `sw.js`) in the vHost or proxy.
- *nginx:* `index app.html;` plus `try_files $uri /index.php?$query_string;` for `/api/` and
  `/admin`; headers as in `public/.htaccess`.

**Operation:** cron jobs `php app/bin/backup.php` (daily) and
`php app/bin/purge.php --expired-tokens` (hourly). `php app/bin/check-env.php` checks the setup.
Updates: unpack the new package (without overwriting `app/config.php` and the private directory),
then run `php app/bin/migrate.php`.

## Content and solution keys

- Tasks per variant: `content.<A|B|C>.json` (public, delivered to the app); keys:
  `key.<A|B|C>.json` (server only).
- Both live in the **private directory** outside the document root (`DATA_DIR`). The installer
  copies the samples from `data/sample/` there; replace them with your own tasks.
- Content and keys are validated on load (among other things: every key sums to 100 points). The
  admin backend shows errors under "Inhalte".
- `php app/bin/check-leak.php` makes sure no key ends up in delivered files.

## Development

```bash
composer install
php app/bin/install.php                 # or /install in the browser
php -S localhost:8080 -t public public/index.php
composer test                           # PHPUnit
composer analyse                        # PHPStan (level 8)
composer cs                             # PHP CS Fixer (PSR-12)
npm install && npm run unit             # JS unit tests
npx playwright test                     # E2E (most specs need no server)
php -d extension=zip tools/build-release.php   # release package into dist/
```

Architecture: small own PHP front controller (no framework), MariaDB via PDO, PWA in vanilla
JavaScript ES modules without a build step, service worker, PDF generated in the browser with
pdf-lib. Contribution guide and conventions (German): [CLAUDE.md](CLAUDE.md).

## Security

Please report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE) © 2026 Torsten B. Bundled libraries and fonts have their own licenses, see
[THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
