# Third-party notices / Drittanbieter-Lizenzen

BwDLZ Lindenhagen itself is licensed under the MIT License (see `LICENSE`).
The following components are shipped with the application under their own licenses.
Die folgenden Bestandteile werden mit der Anwendung unter ihren eigenen Lizenzen ausgeliefert.

## Browser libraries (`public/lib/`)

| Component | Version | License | License file |
| --- | --- | --- | --- |
| pdf-lib | 1.17.1 | MIT | `public/lib/pdf-lib/LICENSE.md` |
| @pdf-lib/fontkit | 1.1.1 | MIT | `public/lib/fontkit/LICENSE.txt` |
| idb | 8.0.0 | ISC | `public/lib/idb/LICENSE` |

## Fonts (`public/fonts/`)

| Font | Use | License | License file |
| --- | --- | --- | --- |
| Noto Sans (variable, Latin subset) | user interface | SIL Open Font License 1.1 | `public/fonts/LICENSE-NotoSans-OFL.txt` |
| Source Sans 3 (Regular, Semibold) | answer PDF | SIL Open Font License 1.1 | `public/fonts/LICENSE-OFL.md` |

## PHP packages

The application has no PHP runtime dependencies. The release package contains only a small own
PSR-4 autoloader (`vendor/autoload.php`, MIT). Development tools (PHPUnit, BSD-3-Clause; PHPStan, MIT;
PHP CS Fixer, MIT) are installed with `composer install` and are not part of the release package.

## Development tools (Node.js, not shipped)

Playwright (Apache-2.0) and @axe-core/playwright (MPL-2.0) are used only for local end-to-end tests.

## Emoji

The logo is the Unicode character U+1F3DB (classical building), rendered by the system emoji font
of the user's device; no image file is shipped.
