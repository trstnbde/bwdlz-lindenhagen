# CLAUDE.md – Praktische Übung VFA (PWA, PHP)

Leitfaden für Claude Code beim Entwickeln dieser Anwendung. Lies diese Datei vollständig, bevor du Code schreibst, und halte dich an die hier festgelegten Entscheidungen. Weiche nur ab, wenn eine Anforderung technisch nicht erfüllbar ist, und dokumentiere das im Pull Request.

- Betrieb einer konkreten Instanz (URL, Server, Termine): `CLAUDE.local.md` (nicht im Repository).
- Hosting: PHP 8.2+ mit MariaDB/MySQL hinter Apache, LiteSpeed/OpenLiteSpeed oder nginx (siehe 9). Installation über den Web-Assistenten `/install` oder `php app/bin/install.php`.
- Lizenz: MIT (Drittlizenzen in `THIRD-PARTY-NOTICES.md`)
- Version: 1.0.0 (`app/src/Version.php`), Repository: https://github.com/trstnbde/bwdlz-lindenhagen
- Autor: Torsten B. (https://github.com/trstnbde)
- Sprache der Oberfläche: Deutsch (Sie-Form). Sprache im Code, in Bezeichnern und Commits: Englisch.

## 1. Zweck

Die Anwendung „BwDLZ Lindenhagen“ ist der praktische Teil eines Auswahlverfahrens für Auszubildende (Verwaltungsfachangestellte, Bundesverwaltung). 25 Teilnehmende bearbeiten in fünf Läufen zu je fünf Personen eine 30-minütige Übung an PCs im Vollbildmodus (1920 × 1080). Die Übung spielt in einer fiktiven unteren Bundesbehörde der Bundeswehrverwaltung, dem „BwDLZ Lindenhagen“, mit den Sachgebieten Sg 1 Ausrüstung (Beschaffung), Sg 2 Infrastruktur (Facility Management) und Sg 3 Personal (HR); die Teilnehmenden arbeiten in Sg 3. Sie besteht aus drei Teilen mit festen Zeitfenstern und ausschließlich geschlossenen Antwortformaten. Vor jedem Teil steht ein geführtes Tutorial mit Beispielaufgabe (höchstens 2 Minuten, Start per Knopf oder automatisch, siehe 5.1a); zusammen höchstens 30 Minuten. In Teil 1 stehen Aufgabenstellung und Geschäftsverteilungsplan im gelben, aufklappbaren Kasten „Bearbeitungshinweise“ in der rechten Spalte (Layout „Arbeitsplatz“, siehe 8.2); Richtlinie und Beschaffungsrichtlinie stehen in Teil 2 und 3 in einem hellgelben, aufklappbaren Kasten mit Infosymbol über Fallunterlagen bzw. Angeboten. Der 2-Minuten-Hinweis ist rot (in Teil 1 als Hinweisfeld über der Nachricht). Wer alle Aufgaben eines Teils bearbeitet hat, kann den Teil vorzeitig abschließen. Läufe können im Backend hinzugefügt und gelöscht werden (Löschen nur, solange niemand im Lauf begonnen hat).

| Teil | Inhalt | Aufgaben | Zeitfenster | Punkte |
| --- | --- | --- | --- | --- |
| 1 | Postkorb | 10 Eingänge + Nacheingang | 08:00 min | 35 |
| 2 | Antragsbearbeitung (Fahrkostenerstattung) | 5 Fälle | 09:00 min | 40 |
| 3 | Angebotsvergleich (Headsets) | 5 Fragen | 07:00 min | 25 |
| Summe | | | 24:00 min + 3 × max. 2:00 min Beispiel | 100 |

Ergebnis ist die Summe der Rohpunkte. Keine Gewichtung, keine Ausschlussgrenze.

Die Termine der Läufe werden im Backend gepflegt (Zeitzone aus der Konfiguration, Standard Europe/Berlin).

## 2. Nicht verhandelbare Regeln

1. **Lösungsschlüssel nur auf dem Server.** Lösungen, Punktwerte je Option und Bewertungslogik liegen außerhalb des Document Root und dürfen nie in ausgelieferten Dateien, im Service-Worker-Cache, in API-Antworten an die PWA oder im Antwort-PDF landen. Ein Test prüft das (siehe 11).
2. **Echte Inhalte nie ins Repository.** Das Repository steht unter MIT-Lizenz und ist öffentlich. Echte Aufgabentexte und Schlüssel liegen im privaten Datenverzeichnis außerhalb des Docroot (`DATA_DIR`, Vorlage `data/private/` in `.gitignore`). Die Beispielinhalte in `data/sample/` (Varianten A–C mit Schlüsseln) sind zur Veröffentlichung freigegeben und dienen als Vorlage und Testdaten.
3. **Keine Namen.** Das System kennt nur dreistellige IDs. Keine Felder für Namen, E-Mail oder Geburtsdatum der Teilnehmenden.
4. **Keine externen Laufzeitabhängigkeiten.** Keine CDNs, keine Webfonts von Dritten, kein Tracking. JavaScript-Bibliotheken und Fonts liegen vendored in `public/vendor/` mit ihren Lizenzdateien.
5. **Kein Ergebnis für Teilnehmende.** Die PWA zeigt keine Punkte und keine richtigen Antworten. Am Ende erscheint nur „Übung abgeschlossen“.
6. **Antworten gehen nicht verloren.** Jede Antwort wird sofort lokal (IndexedDB) gespeichert und an den Server übertragen, sobald eine Verbindung besteht. Ein Netzausfall unterbricht die Übung nicht.
7. **Keine Hoheitszeichen.** Kein Bundesadler, keine Logos der Bundeswehr oder anderer realer Behörden, keine Logos von Microsoft (die Oberfläche erinnert nur im Aufbau an Outlook). Logo und Favicon der fiktiven Behörde ist das Emoji 🏛️ (classical building).
9. **Zugriffsschutz.** Ein zusätzlicher Passwortschutz der gesamten App per `.htaccess` (HTTP Basic Auth, Passwortdatei `app/.htpasswd`) ist optional; er wird im Installer eingerichtet (`BASIC_AUTH_FILE`, leer = aus) und greift nur unter Apache. Die Wurzel-`.htaccess` wird aus `app/templates/htaccess.root.dist` erzeugt (`php app/bin/install.php --write-htaccess`). Das Teilnehmenden-Token wird im Header `X-Exam-Token` übertragen, nicht in `Authorization`, damit beide Varianten funktionieren.
8. **Nichts cachen, was dynamisch ist.** Alle Antworten von `/api/*` und `/admin/*` senden `Cache-Control: no-store`. Ein vorgeschalteter Cache (z. B. Varnish) darf diese Pfade nicht cachen (siehe 9).

## 3. Architektur

Eine PWA braucht im Browser HTML, CSS und JavaScript; der Service Worker ist zwingend JavaScript. „PHP“ heißt hier: Server, API, Admin-Backend und Auslieferung laufen vollständig in PHP. Für den Betrieb wird kein Node.js gebraucht, und es gibt keinen Build-Schritt auf dem Server.

### 3.1 Stack

- **Server:** PHP 8.2 oder neuer (die höchste verfügbare 8.x-Version wählen), eigener schlanker Front Controller, Composer nur für wenige Bibliotheken. Kein Full-Stack-Framework: Das hält den Speicherbedarf pro Request klein (Limit 384 MB, 10 PHP-Prozesse) und das Deployment per SSH einfach.
- **Datenbank:** MariaDB über PDO, InnoDB, `utf8mb4`. Migrationen als nummerierte SQL-Dateien, ausgeführt per CLI-Skript.
- **Client:** Vanilla JavaScript als ES-Module ohne Bundler, eine kleine eigene Komponentenschicht (Funktionen, die DOM rendern) und CSS mit Custom Properties. Kein Framework, damit keine Build-Kette nötig ist und der Code für Prüfende lesbar bleibt.
- **PDF im Browser:** pdf-lib mit @pdf-lib/fontkit (beide MIT), vendored. Das Antwort-PDF muss offline entstehen, deshalb nicht auf dem Server.
- **Lösungsbogen:** druckoptimierte HTML-Seite im Admin-Backend, PDF über die Druckfunktion des Browsers. Keine PHP-PDF-Bibliothek nötig.
- **Live-Status:** Polling alle 3 Sekunden, kein Server-Sent Events. Lang laufende Requests würden auf dem Shared Hosting PHP-Prozesse blockieren.

### 3.2 Composer-Abhängigkeiten

Nur diese, alle mit der MIT-Lizenz verträglich:

- keine Laufzeitabhängigkeiten (TOTP wurde am 17.11.2026 entfernt; Admin-Login nur mit Benutzername und Passwort, zusätzlich Basic Auth)
- `phpunit/phpunit` (BSD-3, nur dev)
- `phpstan/phpstan` (MIT, nur dev)
- `friendsofphp/php-cs-fixer` (MIT, nur dev)

Weitere Abhängigkeiten nur nach Rücksprache. Vor jeder Aufnahme die Lizenz prüfen: MIT, BSD, ISC und Apache-2.0 sind unproblematisch; Copyleft-Lizenzen (GPL, AGPL, MPL bei ausgelieferten Dateien) nur nach Rücksprache. Neue ausgelieferte Bestandteile in `THIRD-PARTY-NOTICES.md` eintragen.

### 3.3 Verzeichnisstruktur

```
/                         (Home-Verzeichnis des Webhostings, außerhalb des Docroot)
├─ app/
│  ├─ src/
│  │  ├─ Http/            Router, Request, Response, Middleware (Auth, CSRF, Rate Limit, No-Store)
│  │  ├─ Exam/            Session, Zeitfenster, Antworten, Submit, PDF-Upload
│  │  ├─ Admin/           Login, TOTP, Läufe, IDs, Live-Status, Ergebnisse, Itemanalyse, Handauswertung, Export
│  │  ├─ Content/         Laden und Validieren der Inhalte (öffentlich und Schlüssel getrennt)
│  │  ├─ Scoring/         Bewertung (nur serverseitig)
│  │  ├─ Domain/          IdCheck, SeededShuffle, TimeWindow, Variant
│  │  └─ Infra/           Db (PDO), Config, Logger, Clock
│  ├─ templates/          PHP-Templates für Admin-Seiten und Lösungsbogen (Ausgabe immer escaped)
│  ├─ migrations/         001_init.sql, 002_….sql
│  ├─ bin/                migrate.php, create-admin.php, draw-ids.php, backup.php, purge.php
│  └─ tests/              PHPUnit
├─ data/
│  ├─ sample/             Beispielinhalte (im Repo)
│  └─ private/            echte Inhalte und Schlüssel (gitignored, nur auf dem Server)
├─ public/                Document Root
│  ├─ index.php           Front Controller für /api/* und /admin/*
│  ├─ .htaccess           Rewrite auf index.php, Sicherheits-Header, No-Store für API/Admin
│  ├─ app.html            PWA-Shell
│  ├─ sw.js               Service Worker
│  ├─ manifest.webmanifest
│  ├─ js/                 ES-Module der PWA und des Admin-Backends
│  ├─ css/
│  ├─ fonts/              selbst ausgelieferte Fonts (Noto Sans variabel für die Oberfläche, Source Sans 3 für das PDF; OFL)
│  └─ vendor/             pdf-lib, fontkit, idb mit Lizenzdateien
├─ e2e/                   Playwright-Tests (laufen lokal, nicht auf dem Server)
├─ composer.json
├─ LICENSE                MIT-Lizenz
├─ THIRD-PARTY-NOTICES.md Lizenzen der mitgelieferten Bibliotheken und Schriften
├─ README.md / README.en.md
├─ CHANGELOG.md
├─ tools/                 build-release.php (Release-Paket)
└─ CLAUDE.md
```

Der Document Root wird in der Hosting-Verwaltung auf `public/` gesetzt. Lässt sich das nicht einstellen, sperrt eine `.htaccess` im Wurzelverzeichnis alle Pfade außer `public/`; das muss ein Test gegen den Server prüfen (siehe 11).

## 4. Fachliche Logik

### 4.1 IDs

- Dreistellig, Format `d1 d2 d3` mit Prüfziffer `d3 = (d1 + d2) mod 10`. Beispiel: 47 → `471`.
- 100 gültige IDs; `bin/draw-ids.php` zieht 25 mit `random_int()`, schließt `000` aus und weist sie Läufen zu.
- Die PWA prüft die Prüfziffer lokal und meldet Fehler sofort („Bitte prüfen Sie Ihre ID“). Die Gültigkeit (ausgegeben, Lauf gestartet, nicht abgeschlossen) prüft der Server.

### 4.2 Zeitsteuerung

- Teile laufen nacheinander: Erklärung + Beispiel 1 → Teil 1 → Erklärung + Beispiel 2 → Teil 2 → Erklärung + Beispiel 3 → Teil 3 → Abschluss. Die Teile heißen in UI, PDF und Backend „Teil 1/2/3“.
- Die Erklärungsseiten liegen außerhalb der Zeitfenster. Die Anmeldung ist erst möglich, wenn die Aufsicht den Lauf gestartet hat (ein Schritt „Lauf starten“, kein gesondertes Freischalten). Jeder Teil startet per Knopf „Teil n starten“ oder spätestens 2 Minuten nach der Anmeldung (Teil 1) bzw. dem Ende des vorherigen Teils automatisch.
- Kein Zurück in einen früheren Teil. Vorzeitiger Abschluss: Sind alle Felder eines Teils beantwortet, kann der Teil mit „Teil n abschließen“ (Bestätigung ohne Modal) beendet werden; in Teil 1 erst, wenn der Nacheingang eingegangen ist. Danach folgt wie sonst die Erklärungsseite des nächsten Teils. Der Server setzt `ends_at` auf den Abschlusszeitpunkt (`POST /api/part/{part}/finish`, nie vor `late_at`). Wer nicht abschließt, kann seine Antworten bis zum Ablauf prüfen.
- Zeitverlängerung je ID in Prozent (Standard 0, z. B. 50). Sie gilt für jedes Zeitfenster proportional.
- Der Server ist Zeitquelle: Beim Start eines Teils speichert er `started_at` und berechnet `ends_at` (UTC in der Datenbank, Anzeige Europe/Berlin). Der Client ermittelt beim Login den Versatz zur Serverzeit. Neuladen setzt die Uhr nicht zurück.
- Offline läuft die Uhr lokal weiter. Antworten werden mit Client-Zeitstempel gepuffert. Der Server übernimmt beim Synchronisieren Antworten bis `ends_at + 10 s` und protokolliert Abweichungen.
- Warnhinweise bei 2:00 (Schwelle `TimeWindow::WARN_SECONDS`, an den Client als `warnAt`) und 0:30 Restzeit, kein Modal. Teil 1: rotes Hinweisfeld über der Nachricht (`role="alert"`, einmal angekündigt, danach stille Aktualisierung), die Restzeit in der Kopfzeile wird `#ffd27a`. Teil 2/3: Banner, angekündigt über `aria-live="polite"`.

### 4.3 Reihenfolge und Varianten

- Je Tag eine Zahlenvariante: A (08.12.), B (10.12.), C (16.12.). Die Variante gilt für den Lauf und wird im Admin festgelegt.
- Die Reihenfolge der Eingänge in P, der Fälle in F und der Antwortoptionen in Teil 2 wird je ID gemischt. Fest sind die Optionen in Teil 1 (Klasse: sofort, heute, diese_woche, ablegen; Zuständigkeit: sg1, sg2, sg3, keine; Schritt: unterlagen_anfordern, ablegen, selbst, termin_verschieben, weiterleiten) und in Teil 3 (Angebote A–D alphabetisch, Beträge aufsteigend). Der Server liefert eine Seed-Zahl (HMAC-SHA256 aus ID und Variante mit `SEED_SECRET`, gekürzt); der Client mischt mit einem deterministischen PRNG (mulberry32). Server und Client nutzen denselben Algorithmus; ein Test vergleicht beide Implementierungen.
- Jedes Item hat eine kanonische Kennung (siehe 4.4). Gespeichert, bewertet und ins PDF geschrieben wird immer kanonisch, nie nach angezeigter Position. Optionen werden über ihre `value`-Kennung übertragen, nie über den Index.

### 4.4 Items und Punkte

Kanonische Kennungen und Punkte. Die richtigen Antworten stehen ausschließlich in `data/private/key.<variante>.json`.

**Teil 1 Postkorb (35 Punkte)**

- `1-01`–`1-10`, je drei Felder:
  - `klasse`: sofort | heute | diese_woche | ablegen – 1 Punkt
  - `zustaendigkeit`: sg1 | sg2 | sg3 | keine – 1 Punkt
  - `schritt`: selbst | weiterleiten | unterlagen_anfordern | termin_verschieben | ablegen – 1 Punkt
- Der Schlüssel kann je Feld mehrere richtige Werte enthalten (z. B. `["heute","sofort"]`).
- `1-N`: Nacheingang. Erscheint bei 50 % des Zeitfensters von Teil 1 (Standard 4:00) als neue Nachricht mit „Neu“-Markierung (gelb hinterlegt) und einer deutlichen, nicht modalen Karte „Neue Nachricht eingegangen“ unten rechts, die bis zum Öffnen oder Schließen stehen bleibt, hat kein Antwortfeld und bringt 0 Punkte. Er bezieht sich auf ein im Schlüssel festgelegtes Ziel-Item (`late.target`, z. B. `1-02`).
  - Das Feld `klasse` des Ziel-Items zählt 6 Punkte (statt 1) und wird nur auf dem Endstand bewertet (richtig: sofort oder heute). Ein Zwischenstand wird nicht erfasst (kein Snapshot).

**Teil 2 Antragsbearbeitung (40 Punkte)**

- `2-1`–`2-5`, je drei Felder:
  - `entscheidung`: bewilligen | ablehnen | nachfordern – 3 Punkte
  - `nummer`: 1–6 (Nummer der Richtlinie), **Mehrfachauswahl** mit Hinweis – 2 Punkte nach „vertretbarer Menge“ (Schlüsseltyp `subset`): mindestens eine Nummer gewählt und alle gewählten stehen im Schlüssel, sonst 0. Ein Einzelwert aus älteren Antworten zählt als Liste mit einem Element.
  - `unterlage`: antrag | anlage1 | anlage2 | fehlt – 1 Punkt
- `2-1.betrag`, `2-2.betrag`: Auswahl aus vier Beträgen – je 5 Punkte.

**Teil 3 Angebotsvergleich (25 Punkte)**

- `3-1` Mehrfachauswahl (Angebote mit Lieferzeit innerhalb der Frist) – 6 Punkte; exakt richtig 6, genau ein Fehler 3, sonst 0. Ein Fehler ist ein fehlendes richtiges oder ein zusätzliches falsches Element.
- `3-2` Einfachauswahl (verspäteter Eingang) – 3 Punkte
- `3-3` Einfachauswahl (Gesamtpreis B) – 5 Punkte
- `3-4` Einfachauswahl (Gesamtpreis A) – 5 Punkte
- `3-5` Einfachauswahl (Zuschlag) – 6 Punkte

Summe: Teil 1 9 × 3 + (6 + 1 + 1) = 35, Teil 2 30 + 10 = 40, Teil 3 25; gesamt 100. Ein Test stellt sicher, dass jeder Schlüssel genau 100 Punkte ergibt.

### 4.5 Inhaltsformat

- `data/<sample|private>/content.<variante>.json`: öffentlicher Teil (Texte, Anlagen, Optionen, Geschäftsverteilungsplan, Richtlinie, Angebote). Wird über `GET /api/content` an die PWA ausgeliefert.
- `data/<sample|private>/key.<variante>.json`: Schlüssel und Punkte je Option. Wird nur in `app/src/Scoring` gelesen.
- Beide Dateien werden beim ersten Laden gegen ein JSON-Schema (eigene Validierung in `Content/`) geprüft und bei Erfolg in APCu zwischengespeichert. Fehlerhafte Inhalte führen zu einer klaren Fehlermeldung im Admin, nicht zu einer halb funktionierenden Übung.
- Texte im Inhalt sind eine Markdown-Teilmenge (Absätze, Listen, Tabellen, Fettdruck). Der Client rendert sie mit einem eigenen kleinen Parser ohne HTML-Durchlass.

## 5. Teilnehmenden-PWA (`/`)

### 5.1 Ablauf

1. Startseite: Eingabe der ID (drei große Ziffernfelder, `inputmode="numeric"`, Auto-Fokus). Anzeige von Lauf und Datum nach erfolgreicher Prüfung.
2. Vor jedem Teil ein geführtes Tutorial (5.1a) am Beispiel: eine Beispielnachricht, ein Beispielfall, eine Beispielfrage.
3. Teile P, F, V mit Zwischenseiten.
4. Abschluss: PDF erzeugen, lokal speichern, hochladen; Anzeige „Übung abgeschlossen. Bitte bleiben Sie am Platz, bis die Aufsicht Sie anspricht.“

### 5.1a Geführtes Tutorial

- Auf jeder Erklärungsseite startet automatisch ein Tutorial (`public/js/tutorial.js`, Schritte in `views/brief.js`): nicht modale Sprechblase neben dem hervorgehobenen Bereich, „Schritt n von N“, höchstens 7 Schritte, kleine Aufgaben am Beispiel (Eingang wählen, Reiter öffnen, Antworten setzen, Kasten öffnen), kein Hinweis auf den Nacheingang von Teil 1 (auch nicht im Erklärtext); Teil 1 hat sechs Schritte), automatische Weiterschaltung nach erledigter Aufgabe, „Zurück“, „Weiter“, „Tutorial überspringen“ (auch Esc), „Tutorial wiederholen“. Fortschritt in `ui.tutorial[part]`. Unter 1000 px Breite unten als Blatt.
- Die vollständige Erklärung bleibt aufklappbar; „Teil n starten“ ist jederzeit verfügbar, der automatische Start nach 2 Minuten bleibt. Regressionstest: `e2e/tutorial.spec.mjs`.

### 5.2 Antwort-PDF

- Erzeugt im Browser mit pdf-lib und eingebettetem, selbst ausgeliefertem Font.
- **Eine** A4-Seite (Ränder 36 pt), Kopf: „Praktische Übung – Antwortprotokoll“, ID, Datum, Lauf, Variante, rechts der Code für die Handauswertung.
- Je Teil eine Überschriftzeile mit Start- und Endzeit; darunter die Items in **zwei Spalten**, spaltenweise in kanonischer Reihenfolge, mit Item-Kennung, Feldname und **Antworttext** (nicht Position). Leere Antworten als „keine Angabe“. Die Schrift (9 bis 7 pt) wird so gewählt, dass alles auf die Seite passt; erst wenn selbst 7 pt nicht reichen, folgt eine zweite Seite. Regressionstest: `e2e/pdf.spec.mjs` (alle Felder mit den längsten Optionen = 1 Seite).
- Unter dem Kopf der **Code für die Handauswertung** (auch auf der Abschlussseite): alle Antworten, ID und Variante als Zahl in gemischter Basis mit CRC-16/CCITT, geschrieben in 57 eindeutigen alphanumerischen Zeichen (ohne 0 O o 1 l I), 30 Zeichen in 6 Gruppen à 5; Groß-/Kleinschreibung zählt. Implementierungen `public/js/handcode.js` und `app/src/Domain/HandCode.php` mit gemeinsamen Testvektoren; feste Wertelisten in `Schema::CODE_VALUES`.
- Fuß: Seitenzahl, SHA-256 (Web Crypto) über die kanonische JSON-Darstellung der Antworten. Der Server berechnet denselben Hash; ein Test sichert gleiche Kanonisierung.
- Keine Punkte, kein Ergebnis, keine richtigen Antworten.
- Dateiname: `antworten_<ID>_<YYYY-MM-DD>_lauf<n>.pdf`. Speicherung per Download (die IT konfiguriert den Browser so, dass ohne Rückfrage in einen festen Ordner gespeichert wird). Zusätzlich Upload an `POST /api/pdf`, sobald online. Der Server speichert PDFs außerhalb des Docroot.

### 5.2a Neu starten

Auf der Seite „Übung abgeschlossen“ erscheint nach dem Speichern des PDF der Knopf „Neu starten“. Er löscht Sitzung und lokale Antworten und führt zur Anmeldung, damit am selben PC der nächste Lauf beginnen kann. Noch nicht übertragene Aufträge bleiben in der Warteschlange; jeder Auftrag trägt das Token seiner Sitzung und wird nachgesendet.

### 5.2b Notfall- und Audit-Modus (ID 999)

- Die Anmelde-ID `999` (sonst wegen der Prüfziffer ungültig, vom Server nie ausgegeben) öffnet die Offline-Einrichtung: Kandidaten-ID (lokale Prüfziffer; leer = Audit mit ID 999), Lauf (Liste der regulären Läufe vom letzten Online-Aufruf oder Audit), Variante A/B/C (Auswahl durch die Aufsicht, kein Vorschlag), optional Zeitverlängerung.
- Die Übung läuft dann vollständig ohne Backend: Uhr, Teilstarts, Antworten und Nacheingang nur lokal; keine Anfragen an `/api/*`. Erklärung + Beispiel vor jedem Teil wie online; Teil 1 wartet nicht auf die Aufsicht.
- Lauf „Audit“ läuft **ohne Zeitvorgabe** (`session.untimed`): keine Restzeit (Kopfzeile „ohne Zeitvorgabe“), keine Warnhinweise, kein automatischer Start der Teile, keine Zeitverlängerung; der Nacheingang erscheint 10 s nach Start von Teil 1; „Teil n abschließen“ ist jederzeit möglich, auch mit offenen Feldern (Teil 1 nach dem Nacheingang). Das PDF vermerkt „Audit ohne Zeitvorgabe“. Regressionstest: `e2e/audit.spec.mjs`.
- Voraussetzung: Der PC war einmal online. Dabei lädt die App die öffentlichen Inhalte aller Varianten über `GET /api/offline-content` (ohne Teilnehmenden-Token, hinter Basic Auth, IP-Liste, nie Schlüssel) in IndexedDB; die App-Shell hält der Service Worker.
- Ergebnis: Antwort-PDF mit Hinweis „Offline-Modus“ (Download), Auswertung über die Handauswertung im Backend.

### 5.2c Anfragedisziplin (Shared Hosting, gemeinsame IP des IT-Raums)

- Die Upload-Warteschlange wiederholt Fehler und zurückgestellte Aufträge (z. B. 409 „noch nicht“) mit exponentiellem Backoff von 2 s bis 10 s. Während des Backoffs lösen neue Antworten, Heartbeat oder `online`-Ereignisse keine vorzeitige Anfrage aus. Regressionstest: `e2e/backoff.spec.mjs`.
- Heartbeat: 3 s nur, solange auf den Laufstart gewartet wird; sonst 10 s; bei ungültiger Sitzung 60 s; nach Abschluss keiner.
- Admin-Live-Status: Polling 3 s nur im sichtbaren Tab, bei Fehlern bis 30 s.
- Service Worker: Vorab-Cache mit höchstens 4 gleichzeitigen Abrufen, Revalidierung statt Neudownload.

### 5.3 Offline

- `sw.js` (handgeschrieben, kein Workbox) cacht App-Shell, JS, CSS, Fonts und Übungsseite mit versioniertem Cache-Namen. `/api/*` und `/admin/*` werden nie gecacht.
- Der öffentliche Inhalt der Variante wird beim Login geladen und in IndexedDB gehalten.
- Antwort-Warteschlange in IndexedDB mit Wiederholung (exponentielles Backoff, max. 10 s). Kein Verlass auf Background Sync.
- Statusanzeige in der Fußzeile: „Gespeichert 09:12:41“ oder „Offline – Ihre Antworten werden gespeichert“.

## 6. Admin-Backend (`/admin`)

- Serverseitig gerenderte PHP-Seiten mit progressiver Verbesserung durch JavaScript (Polling, Sortierung). Ausgabe immer mit `htmlspecialchars` escaped.
- Login mit Benutzername und Passwort (`password_hash` mit `PASSWORD_ARGON2ID`, sonst `PASSWORD_DEFAULT`), kein TOTP; davor liegt die Basic Auth der gesamten App. Session-Cookie: `HttpOnly`, `Secure`, `SameSite=Strict`, eigener Session-Name, 8 Stunden. CSRF-Token für alle schreibenden Formulare.
- Rollen:
  - `aufsicht`: Live-Status, Lauf starten, Platz zurücksetzen, Zeitverlängerung setzen
  - `testleitung`: zusätzlich Ergebnisse, Itemanalyse, Exporte, IDs, Varianten, Handauswertung, Benutzerverwaltung, Einstellungen. Der initiale Benutzer heißt „Testleitung“.
- **Einstellungen**: URLs für Nutzungsbedingungen, Datenschutzerklärung und Impressum (nur http/https). Die PWA zeigt sie als Links in der Fußzeile (`GET /api/legal`).
- **Installer**: Beim ersten Start (`/install`, nur ohne `app/config.php` und nur mit dem Einmal-Schlüssel aus `app/install.token`; alternativ `php app/bin/install.php`) werden Datenbank, privates Verzeichnis, Zeitzone, IT-Raum-IPs, Basic-Auth-Zugang, Passwort der Testleitung und die drei Links abgefragt. Er schreibt die Konfiguration außerhalb des Docroot, die `.htpasswd`, die Wurzel-`.htaccess`, führt die Migrationen aus und sperrt sich danach.
- Seiten:
  - **Läufe**: Läufe mit Datum, Uhrzeit, Variante, Status (geplant, läuft, beendet). Ein Knopf „Lauf starten“ öffnet Anmeldung und Übung zugleich (Migration 004 setzt Alt-Status „freigeschaltet“ auf „geplant“).
  - **Live-Status** (Polling 3 s): Kacheln je ID mit aktuellem Teil, Restzeit, Anzahl beantworteter Items, letzter Kontakt, Synchronisierungsstand.
  - **Ergebnisse**: Tabelle mit ID, Lauf, Variante, Punkte P, F, V, Gesamt, Quelle (automatisch, Hand); sortier- und filterbar; CSV-Export (UTF-8 mit BOM, Semikolon); PDF je ID abrufbar.
  - **Itemanalyse**: Lösungsquote je Item und Feld, Wahlhäufigkeit je Option, getrennt nach Variante; online abgeschlossene und per Hand ausgewertete IDs (Handauswertung hat Vorrang), Anzahl je Quelle.
  - **Handauswertung**: Eingabe des Codes aus dem Antwort-PDF bzw. der Abschlussseite; der Server prüft Prüfsumme, ID und Variante, zeigt eine Vorschau aller Antworten und speichert nach Bestätigung; Kennzeichnung als Handeingabe; Abgleich über die Prüfsumme, falls später Online-Daten eintreffen.
  - **Lösungsbogen**: druckoptimierte Seite je Variante mit kanonischer Item-Reihenfolge und Punkten (nur Rolle `verantwortlich`).
  - **IDs**: IDs ziehen für einen gewählten Lauf oder alle Läufe (bis zur Anzahl je Lauf, vorhandene bleiben), Lauf zuordnen, sperren, Zeitverlängerung. CLI: `draw-ids.php --per-run=5 [--run=<id>]`.
  - **Daten**: Sicherung herunterladen, alle Teilnahmedaten löschen (Bestätigung durch Eingabe von „LÖSCHEN“).
- Alle schreibenden Admin-Aktionen landen im Audit-Log (wer, was, wann).

## 7. API (Auszug)

Alle Endpunkte JSON, `Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store`. Teilnehmenden-Authentifizierung über ein zufälliges Token (32 Byte, nur als Hash in der DB), das die PWA in IndexedDB hält und im Header `X-Exam-Token` sendet (der `Authorization`-Header gehört der Basic Auth). Zusätzlich: `GET /api/legal` (öffentliche Links der Fußzeile).

```
POST /api/session            { id }                          → Token, Lauf, Variante, Zeitfenster, Serverzeit, Seed
GET  /api/content            (Token)                         → öffentlicher Inhalt der Variante
GET  /api/time                                               → Serverzeit
GET  /api/run-status         (Token)                         → Laufstatus
POST /api/part/{part}/start  (Token)                         → started_at, ends_at
POST /api/part/{part}/finish (Token) { clientTs }            → vorzeitiger Abschluss, neues ends_at
POST /api/answers            (Token) [{ item, field, value, clientTs }]
POST /api/submit             (Token) { hash }
POST /api/pdf                (Token) multipart/form-data (max. 2 MB, nur application/pdf)

/admin/*                     Login, TOTP, Läufe, IDs, Live-Status (JSON für Polling unter /admin/api/*),
                             Ergebnisse, Itemanalyse, Handauswertung, Exporte, Lösungsbogen, Audit-Log, Löschung
```

Tokens sind an ID und Lauf gebunden, nur während eines laufenden Laufs gültig und laufen eine Stunde nach Laufende ab. Optional begrenzt `ALLOWED_EXAM_IPS` die Teilnehmenden-API auf die öffentliche IP des IT-Raums.

### 7.1 Datenbank (Kern)

```
runs(id, date, starts_at, variant, status)
candidates(code CHAR(3) PK, run_id, time_ext_pct, status, locked)
tokens(hash, candidate_code, expires_at)
parts(candidate_code, part, started_at, ends_at, submitted_at)
answers(candidate_code, item, field, value JSON, client_ts, server_ts, late BOOL)   UNIQUE(candidate_code,item,field)
snapshots(…)                                                     (seit 18.11.2026 ungenutzt)
results(candidate_code, part, points, source ENUM('auto','manual'), computed_at)
pdfs(candidate_code, path, sha256, uploaded_at)
admin_users(id, username, password_hash, totp_secret, role)
audit_log(id, user_id, action, payload JSON, created_at)
rate_limits(key, window_start, count)
```

Antworten werden per `INSERT … ON DUPLICATE KEY UPDATE` gespeichert; ein späterer Client-Zeitstempel gewinnt.

## 8. UI und UX

### 8.1 Grundsätze

- Die Oberfläche erinnert an Outlook: blaue Kopfzeile (🏛️ + „BwDLZ Lindenhagen“; Mitte Ablaufanzeige als `<ol>` mit Nummer und Name „Postkorb“, „Antragsbearbeitung“, „Angebotsvergleich“, aktiver Teil weiß mit `aria-current="step"`; rechts „Restzeit Teil n“ und „Bewerber-ID“), darunter der Arbeitsbereich in Spalten, unten eine weiße Fußzeile. Keine Befehlsleiste, keine Icon-Leiste. Keine Microsoft-Logos.
- Ruhig, sachlich, ohne Ablenkung. Farben als Tokens in `public/css/app.css` (Kopfzeile `#0b4f96`, Primär `#0b5cad`, Text `#1b2430`, Seite `#f3f5f8`, Erfolg `#1e7b45`, Hinweis gelb, Warnung rot, Fokusring 3 px `#f2a900`). Schrift Noto Sans semi-condensed (`font-stretch: 87.5%`), Grundgröße 16 px, Zeilenhöhe 1.5.
- Alles Nötige ist bei 1920 × 1080 und 100 % Zoom ohne Seitenscrollen sichtbar. Nur lange Dokumente (Richtlinie, Anlagen) scrollen innerhalb ihres Bereichs.
- Antworten per Klick auf große Auswahlkarten oder Segment-Schaltflächen, keine Dropdowns. Trefferfläche mindestens 44 × 44 px.
- Status je Item in der Navigation: offen, teilweise, vollständig (Symbol plus Text, nicht nur Farbe).
- Keine Modale während der Übung. Hinweise als Banner oder Toast.
- Die gewählte Antwort ist sofort gespeichert; kein „Speichern“-Knopf.

### 8.2 Layout bei 1920 × 1080

- Kopfzeile 72 px: siehe 8.1; Restzeit und ID je mit Beschriftung 13 px und Wert 24 px fett, durch eine senkrechte Linie getrennt.
- Alle Teile und ihre Beispielseiten (Layout „Arbeitsplatz“): Grid `minmax(0,1fr) minmax(0,2fr) minmax(0,1fr)` (25/50/25), Abstand 16 px, Innenabstand 16/24 px; jede Spalte scrollt für sich, unter 1000 px einspaltig. Spalte 1 Liste mit Fortschritt und „Teil n abschließen“, Spalte 2 Hinweisfeld, Dokumentkarte mit Tabs und Antwortkarte, Spalte 3 „Bearbeitungshinweise“ (Aufgabenstellung + Referenzdokument), Taschenrechner, Notizzettel.
- Fußzeile: Grid `1fr auto 1fr`, links Speicherstatus (in Teil 1 leer, dort steht er in der Antwortkarte), Mitte Nutzungsbedingungen, Datenschutzerklärung, Impressum, rechts Verbindungsstatus.

Je Teil:

- **Teil 2**: Fälle als E-Mail-Liste (Absender als Funktion, Zeit, Büroklammer; Inhaltsfelder `from`, `received`); jeder Antrag ist eine E-Mail: Tab „Antrag“ = Nachrichtentext, Anlagen als Anhang-Tabs mit Dateikachel; „Ihre Entscheidung“ mit Entscheidung, Nummer, Unterlage und bei 2-1/2-2 Betrag; Richtlinie in „Bearbeitungshinweise“.
- **Teil 3**: Fragen; Karte mit einem Tab je Angebot (Angebot A–D als Dokument mit Stückpreis, Konditionen, Lieferzeit, Eingang), keine Vergleichstabelle; „Ihre Antwort“ (3-1 Mehrfachauswahl mit einzeln umschaltbaren Knöpfen); Beschaffungsrichtlinie in „Bearbeitungshinweise“; Taschenrechner mit %-Taste.
- Alle Antwortgruppen stehen im festen Raster mit vier Spalten (Icon über der Beschriftung, min. 92 px); freie Zellen bleiben leer.
- **Teil 1**: Spalte 1 Posteingang-Karte („n von 10 eingeordnet“, Fortschrittsbalken, Einträge als Buttons mit Statussymbol, Absender, Büroklammer, Zeit, Betreff, „Neu eingegangen“; Nacheingang am Ende) und „Teil 1 abschließen“. Spalte 2: rotes Hinweisfeld, E-Mail-Karte mit Tabs „Nachricht“ und je Anhang (Inhaltsfelder `attachments` als Formularseite und `weekday`; Anhänge enthalten nur Angaben, die auch im Text stehen), darunter „Ihre Einordnung“ mit drei nummerierten Gruppen aus `<button aria-pressed>` (4er-Raster, Icons) und Fußleiste „Gespeichert HH:MM:SS“ / „Nächster Eingang“. Spalte 3: drei zugeklappte Kästen „Bearbeitungshinweise“ (Aufgabenstellung + GVP), „Taschenrechner“, „Notizzettel“ (nur lokal in IndexedDB, nie übertragen, nicht bewertet, gemeinsam für alle Teile, wird bei „Neu starten“ gelöscht). Die Beispielseite nutzt dasselbe Layout.
- **F**: links Fallliste; Mitte zweigeteilt: links die Richtlinie (fest, scrollbar, nummerierte Abschnitte), rechts die Fallunterlagen mit Reitern Antrag, Anlage 1, Anlage 2; rechts die Antwortgruppen einschließlich Betrag.
- **V**: Mitte die Vorgabe als Karte und die Angebote als Vergleichstabelle; rechts die vier Fragen und darunter der Taschenrechner.

### 8.3 Responsives Verhalten

Optimiert für 1920 × 1080, funktionsfähig bis 768 px Breite:

- ≥ 1600 px: drei Spalten wie oben.
- 1280–1599 px: drei Spalten mit `300px | 1fr | 400px`; in F stehen Richtlinie und Unterlagen als Reiter statt nebeneinander.
- 1024–1279 px: zwei Spalten; die Navigation wird zur Reiterleiste über dem Inhalt.
- < 1024 px: eine Spalte; Umschalter „Unterlagen | Antworten“.
- Grundgröße 16 px, Zeilenlänge für Fließtext 60–75 Zeichen. Einheiten in `rem`, Container Queries für Komponenten.
- Zoom auf 200 % ohne Funktionsverlust.

### 8.4 Barrierefreiheit

- Ziel WCAG 2.1 AA.
- Vollständige Tastaturbedienung: Tab-Reihenfolge Navigation → Dokument → Antworten (Teil 1: Spalte 1 → 2 → 3). Antwortoptionen in allen Teilen als `<button aria-pressed>` (Einfachauswahl: höchstens eine je Gruppe; 3-1: Mehrfachauswahl); Tabs mit Pfeiltasten. Native Radio-Semantik nur noch in der Offline-Einrichtung.
- Sichtbarer Fokus (3 px Kontur, Kontrast ≥ 3:1). Textkontrast ≥ 4,5:1.
- Countdown nur bei Schwellen per `aria-live` ansagen, nicht jede Sekunde.
- `prefers-reduced-motion` respektieren; Übergänge höchstens 150 ms.
- Alle Bedienelemente mit sichtbaren deutschen Beschriftungen; Tabellen mit `<th scope>`.

### 8.5 Taschenrechner

Grundrechenarten, Prozent (nur Teil 3), Löschen, Rückschritt; der Reihe nach ohne Punkt-vor-Strich, höchstens 14 Stellen, Division durch 0 ergibt „Fehler“; Bedienung per Maus und Tastatur; eine Zeile Verlauf; Dezimalkomma; Ergebnis mit zwei Nachkommastellen. Rechnen mit ganzzahligen Cent-Werten, um Gleitkommafehler zu vermeiden. Eingaben werden nicht gespeichert und nicht übertragen.

## 9. Betrieb

### 9.1 Webserver

- **Apache** (auch Shared Hosting): `public/.htaccess` und die Wurzel-`.htaccess` (aus `app/templates/htaccess.root.dist`) regeln Weiterleitung, Sicherheits-Header, No-Store und den optionalen Verzeichnisschutz.
- **LiteSpeed / OpenLiteSpeed:** `.htaccess` wird nur für Rewrite-Regeln und Header von PHP-Antworten ausgewertet. Zusätzlich `RewriteRule ^$ app.html [L]` in `public/.htaccess`; Header für statische Dateien (CSP, `Cache-Control: no-cache`, `sw.js` mit `Service-Worker-Allowed`) im vHost oder im vorgeschalteten Proxy setzen.
- **nginx:** `index app.html`, `/api/` und `/admin` per `try_files $uri /index.php?$query_string`, Header aus `public/.htaccess` übernehmen.
- Instanzspezifische Abläufe (Server, Pfade, Deployment, Smoke-Test) stehen in `CLAUDE.local.md`.

### 9.2 Betrieb auf Shared Hosting (Beispiel: 10 PHP-Prozesse, 384 MB)

- **Ressourcen:** 10 PHP-Prozesse, 384 MB Memory-Limit pro Prozess. Jeder Request muss kurz sein (Ziel < 200 ms). Keine lang laufenden Verbindungen, kein Long Polling.
- **PHP-Version und Erweiterungen:** die höchste verfügbare 8.x wählen; benötigt werden `pdo_mysql`, `json`, `mbstring`, `openssl`, `apcu` (optional), `sodium` (für Argon2id, sonst Fallback). `bin/check-env.php` prüft das und meldet Fehlendes.
- **Vorgeschalteter Cache (z. B. Varnish):** deaktivieren oder sicherstellen, dass `/api/*` und `/admin/*` nicht gecacht werden; zusätzlich `Cache-Control: no-store, private` und `Vary: Authorization, Cookie` senden. Ein Smoke-Test nach dem Deployment prüft, dass zwei aufeinanderfolgende `GET /api/time` unterschiedliche Werte liefern.
- **TLS:** Zertifikat (z. B. Let's Encrypt), HTTP → HTTPS per `.htaccess` oder Proxy, HSTS.
- **Header per `.htaccess` und PHP:** strikte CSP (`default-src 'self'`; kein `unsafe-inline`, kein `unsafe-eval`), `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff`, `Permissions-Policy` restriktiv, `frame-ancestors 'none'`.
- **Geheimnisse:** `app/config.php` außerhalb des Docroot, nicht im Repo (Vorlage `config.example.php`):

```
DB_DSN, DB_USER, DB_PASS
DATA_DIR          (…/data/private)
STORAGE_DIR       (…/storage für PDFs und Backups, außerhalb Docroot)
SEED_SECRET
ALLOWED_EXAM_IPS  (optional)
TIMEZONE=Europe/Berlin
```

- **Deployment per SSH:** `git pull` (oder `rsync` von lokal), `composer install --no-dev --optimize-autoloader`, `php app/bin/migrate.php`, Cache-Version in `sw.js` erhöhen. Kein Node.js auf dem Server nötig.
- **Cronjobs:** täglich 02:30 `php app/bin/backup.php` (mysqldump in `storage/backups`, 7 Tage aufbewahren); stündlich `php app/bin/purge.php --expired-tokens`.
- **Logs:** eigenes Log in `storage/logs`, ohne Antwortinhalte und ohne IP-Adressen der Teilnehmenden.

## 10. Lizenz und Dateiköpfe

- `LICENSE` enthält den MIT-Lizenztext. In `composer.json` und `package.json`: `"license": "MIT"`; `"authors": [{"name": "Torsten B.", "homepage": "https://github.com/trstnbde"}]`.
- Jede Quelldatei beginnt mit:

```
// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)
```

  In PHP nach `<?php` und `declare(strict_types=1);`, in HTML als Kommentar, in CSS als Blockkommentar.
- Die Fußzeile des Admin-Backends nennt Version, Lizenz und Link zum Quellcode (`App\Version`).

## 11. Tests

- **PHPUnit:** Prüfziffer; Seeded Shuffle (gleiches Ergebnis wie die JS-Implementierung, Vergleich über feste Testvektoren); Zeitfenster mit und ohne Zeitverlängerung; Bewertung aller Felder einschließlich Toleranzen, Mehrfachauswahl-Teilpunkten und Nacheingang (Ziel-Klasse nur Endstand); Summe aller Schlüssel = 100; Validierung der Inhalte; Hash-Kanonisierung (gleiche Testvektoren wie im Client).
- **Schlüssel-Leck-Test:** `app/bin/check-leak.php` durchsucht `public/` nach eindeutigen Markierungen aus `data/sample/key.*.json`. Treffer lassen CI fehlschlagen. Nach dem Deployment prüft ein Smoke-Test, dass `/app/`, `/data/`, `/storage/` und `/composer.json` der Produktiv-URL nicht erreichbar sind.
- **E2E (Playwright, lokal gegen PHP-Built-in-Server und MariaDB im Docker der Entwicklungsumgebung, Viewport 1920 × 1080):** vollständiger Lauf mit Beispielinhalten; Neuladen mitten in Teil F (Restzeit bleibt); Netz aus während P und wieder an (keine Antwort geht verloren); automatisches Weiterschalten; Nacheingang zur richtigen Zeit; PDF wird erzeugt und enthält keine Punkte.
- **Responsive:** Screenshots bei 1920 × 1080, 1440 × 900, 1280 × 720, 1024 × 768 und 768 × 1024; bei 1920 × 1080 kein vertikaler Seiten-Scroll.
- **Barrierefreiheit:** @axe-core/playwright auf allen Seiten ohne Verstöße der Stufen A und AA.
- **Statische Analyse:** PHPStan Level 8, PHP-CS-Fixer (PSR-12).

## 12. Befehle

Lokal:

```
composer install
php app/bin/migrate.php
php app/bin/create-admin.php
php -S localhost:8080 -t public public/index.php   # Entwicklung mit data/sample
composer test          # PHPUnit
composer analyse       # PHPStan
composer cs            # PHP-CS-Fixer
npx playwright test    # E2E (nur lokal)
```

Auf dem Server (SSH):

```
composer install --no-dev --optimize-autoloader
php app/bin/check-env.php
php app/bin/migrate.php
php app/bin/draw-ids.php --per-run=5
```

## 13. Konventionen

- `declare(strict_types=1);` in jeder PHP-Datei; PSR-4-Autoloading unter `App\`.
- Prepared Statements für jede Datenbankabfrage, nie String-Konkatenation.
- Alle UI-Texte der PWA in `public/js/i18n/de.js`, im Admin in `app/templates/i18n/de.php`.
- Datumsformat in der UI `TT.MM.JJJJ`, Uhrzeit `HH:MM`, Beträge `1.234,56 €`.
- Conventional Commits auf Englisch.
- Kleine, überprüfbare Schritte; nach jedem Schritt Tests grün.

## 14. Definition of Done für ein Feature

- Akzeptanzkriterien aus diesem Dokument erfüllt.
- PHPUnit, PHPStan und E2E grün, Schlüssel-Leck-Test grün.
- Bei 1920 × 1080 ohne Seiten-Scroll bedienbar, bei 1024 × 768 funktionsfähig.
- axe ohne Verstöße.
- SPDX-Kopf in allen neuen Dateien.
