# Third-party notices — local document worker

The worker installs pinned packages listed in requirements.txt.

- pypdf 7.3.1: BSD-3-Clause.
- pypdfium2 5.15.2: BSD-3-Clause / Apache-2.0 package licensing; PDFium and its bundled dependencies carry additional notices. Retain the BUILD_LICENSES notices shipped with the installed wheel when packaging or redistributing those binaries.
- Pillow 13.0.0: MIT-CMU.

The worker intentionally does not depend on PyMuPDF. Review the exact installed wheel metadata and bundled notices during release packaging; this file is a summary, not a substitute for upstream license texts.
