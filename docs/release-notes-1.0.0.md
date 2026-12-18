## BwDLZ Lindenhagen 1.0.0

**Deutsch** – Erste öffentliche Version der praktischen Übung für Auswahlverfahren
(Verwaltungsfachangestellte): Teilnehmenden-App (PWA) mit drei Teilen, geführtem Tutorial,
Offline-Betrieb und Antwort-PDF sowie Verwaltungsbereich mit Läufen, Live-Status, Ergebnissen,
Itemanalyse und Handauswertung per Code.

**English** – First public release of the practical exercise for selection procedures
(administrative trainees): participant app (PWA) with three parts, guided tutorial, offline
operation and answer PDF, plus an admin backend with runs, live status, results, item analysis
and hand evaluation by code.

### Installation

1. Download `bwdlz-lindenhagen-1.0.0.zip` and check it against `SHA256SUMS`.
2. Unpack it on the web host and point the document root to `public/`.
3. Create an empty MariaDB/MySQL database (utf8mb4).
4. Open `https://<your-host>/install` and follow the assistant (installation key in
   `app/install.token`).

Requirements: PHP 8.2+ with `pdo_mysql`, `json`, `mbstring`, `openssl`; MariaDB 10.6+ or MySQL 8;
Apache, LiteSpeed/OpenLiteSpeed or nginx; HTTPS. No Composer or Node.js needed on the server.

See `README.md` (Deutsch) or `README.en.md` (English) and `CHANGELOG.md`.
