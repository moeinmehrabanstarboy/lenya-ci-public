# Lenya Docs

Lenya Docs is the public, unauthenticated product-help center served at /docs.

The first implementation uses Laravel routes and an Inertia React presentation. Article content is stored as Markdown under resources/docs/articles; metadata and category ordering live in config/docs.php. DocsCatalog is the content-loading and rendering boundary.

The initial catalog covers verified application areas without treating every route in the source tree as a user-facing, universally available feature. Access can depend on workspace membership, role, entitlement, configuration or provider setup.

See ARCHITECTURE.md, FEATURE-COVERAGE.md, SEARCH-ARCHITECTURE.md and REMAINING-WORK.md.
