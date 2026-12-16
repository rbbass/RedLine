# Vendored libraries

These libraries are copied into the repository so that RedLine loads nothing from third-party servers.

| Library | Version | Source | License | Files |
|---|---|---|---|---|
| PDF.js (`pdfjs-dist`) | 6.5.438 | npm registry | Apache-2.0 (`pdfjs/LICENSE`) | `build/pdf.min.mjs`, `build/pdf.worker.min.mjs`, `standard_fonts/`, `cmaps/`, `wasm/` (JBIG2, OpenJPEG, QCMS decoders) |
| axe-core | 4.14.1 | npm registry | MPL-2.0 (`axe/LICENSE`) | `axe.min.js`, used only by the developer accessibility check |

To update a library, download the new package from the npm registry, replace these files, and update this table.
