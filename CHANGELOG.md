# Changelog

All notable changes are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versions follow [Semantic Versioning](https://semver.org/).

## [1.0.0] – 2026-12-18

First public release.

### Participant app (PWA)

- Three timed parts in the layout "Arbeitsplatz": in-tray (10 messages and a late message),
  application processing (5 travel expense cases), comparison of offers (5 questions).
- Guided tutorial before every part: step cards next to the real controls, small tasks on an
  example, skippable and repeatable, automatic start after at most two minutes.
- Prominent, non-modal notice "Neue Nachricht eingegangen" for the late message in part 1.
- "Maßgebliche Nummer der Richtlinie" in part 2 as multiple choice, scored as a defensible set.
- Answers are saved locally at once (IndexedDB) and synchronised when online; network failures do
  not interrupt the exercise. Server time, per-ID time extension, early finishing of a part.
- Answer protocol as PDF generated in the browser, with SHA-256 and a 30-character
  hand-evaluation code (checksum, unambiguous characters).
- Offline emergency and audit mode (ID 999); the audit run has no time limit.
- Login tolerates slow networks (longer time limits, retries).

### Admin backend

- Runs with a single "Lauf starten" step, live status, drawing IDs for one run or all runs,
  rehearsal runs.
- Results with CSV export, item analysis including hand evaluations, solution sheet.
- Hand evaluation by entering the code from the PDF, with preview and checksum validation.
- Users and roles (Testleitung, Aufsicht), settings for legal links, audit log, backup and deletion.
- Web installer as a six-step assistant with environment check and connection test; CLI installer.

### Project

- MIT License; third-party notices.
- CI (PHPUnit, PHPStan, PHP CS Fixer, key leak test, JS unit tests) and release workflow.
- Release package without Composer or Node.js requirements.
