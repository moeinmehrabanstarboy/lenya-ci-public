# Search architecture

The initial search index is produced by DocsCatalog from article metadata and Markdown body text. The same source files feed individual article pages and the search index.

The index page normalizes Persian/Arabic letter variants (ي/ی, ك/ک), strips direction marks and collapses whitespace before matching. It searches title, excerpt, category, tags and article body text. The q query parameter makes searches directly shareable and preserves the query on initial page load.

The current implementation is a browser-side search over the published catalogue. It does not call an external search provider, create an analytics profile or index authenticated/internal documents. For a substantially larger corpus, evaluate a server-side index and pagination before increasing payload size.


## Query matching and highlighting

The browser search requires every normalized query token to occur in the published article's title, excerpt, category, tags or body text. Tokens may appear in any order and across different fields. Results are ranked with stronger weight for title and excerpt matches while retaining catalogue order for equal scores.

Normalization applies Unicode compatibility normalization, Persian/Arabic Yeh and Kaf normalization, diacritic removal and zero-width/direction-control handling. Highlight ranges are mapped back to the original UTF-16 string offsets so the displayed Persian text is not sliced using normalized-string positions.

Search is a catalogue filter, not an external search service. It returns no result when any query token is absent.
