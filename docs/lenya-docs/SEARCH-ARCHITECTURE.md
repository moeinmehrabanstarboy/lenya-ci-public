# Search architecture

The initial search index is produced by DocsCatalog from article metadata and Markdown body text. The same source files feed individual article pages and the search index.

The index page normalizes Persian/Arabic letter variants (ي/ی, ك/ک), strips direction marks and collapses whitespace before matching. It searches title, excerpt, category, tags and article body text. The q query parameter makes searches directly shareable and preserves the query on initial page load.

The current implementation is a browser-side search over the published catalogue. It does not call an external search provider, create an analytics profile or index authenticated/internal documents. For a substantially larger corpus, evaluate a server-side index and pagination before increasing payload size.
