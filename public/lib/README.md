# Vendored libraries

| Library | Version | File | License |
| --- | --- | --- | --- |
| pdf-lib | 1.17.1 | pdf-lib/pdf-lib.min.js (UMD, `window.PDFLib`) | MIT (pdf-lib/LICENSE.md) |
| @pdf-lib/fontkit | 1.1.1 | fontkit/fontkit.umd.min.js (UMD, `window.fontkit`) | MIT (fontkit/LICENSE.txt) |
| idb | 8.0.0 | idb/idb.js (ES module) | ISC (idb/LICENSE) |

Font: Source Sans 3 (Adobe), SIL Open Font License 1.1, see `/fonts/LICENSE-OFL.md`.

The UMD builds are used because the ES build of fontkit imports `pako` via a bare specifier,
which would require an inline import map (blocked by the CSP).
