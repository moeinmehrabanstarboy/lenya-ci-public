# Lenya Docs

Lenya Docs is the public, unauthenticated product-help center served at `/docs`.

The implementation uses Laravel routes and an Inertia React presentation. Article content is stored as Markdown under `resources/docs/articles`; article metadata and category ordering live in `config/docs.php`. `DocsCatalog` is the content-loading, publication-filtering and safe-rendering boundary.

The catalogue currently contains 29 public articles across 14 categories. It covers the areas backed by route/controller/page evidence, without treating every route in the source tree as a user-facing, universally available feature. Access can depend on workspace membership, role, entitlement, configuration or provider setup.

Task guides cover the verified operational sequence for specialist workflows, including AI action approval, restaurant/hospitality/gaming operations, payroll, tax/cheques and API integrations. Where the current UI exposes only drafts, internal review or Sandbox controls, the guide says so and does not imply live provider execution.

Article helpfulness feedback is persisted per article and browser session using an HMAC session fingerprint. The feedback store does not keep account IDs, raw session identifiers or IP addresses; the public write endpoint is CSRF-protected and rate-limited.

The public catalogue explicitly filters out drafts and non-public content. Raw HTML is stripped from Markdown and unsafe links are rejected. A directory for customers and business parties is documented separately from a full CRM lifecycle; unverified capabilities are not presented as released.

See `ARCHITECTURE.md`, `FEATURE-COVERAGE.md`, `SEARCH-ARCHITECTURE.md`, `GITHUB-DOCS-REFERENCE.md`, `COVERAGE-STATUS.md` and `REMAINING-WORK.md`.
