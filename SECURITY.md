# Security / Sicherheit

## Reporting a vulnerability / Schwachstelle melden

Please do **not** open a public issue. Use GitHub's private reporting instead:
repository tab **Security** → **Report a vulnerability**.

Bitte melden Sie Schwachstellen **nicht** über ein öffentliches Issue, sondern vertraulich über
den Reiter **Security** → **Report a vulnerability** dieses Repositorys.

Please include the affected version, steps to reproduce and the impact. You will receive an
answer within a few working days.

## Supported versions / Unterstützte Versionen

| Version | Supported |
| --- | --- |
| 1.0.x | yes |

## Scope notes / Hinweise

- Solution keys must never reach the browser (see `app/bin/check-leak.php`). A key leak is a
  security issue.
- The application stores no names of participants, only three-digit IDs.
