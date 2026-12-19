# Lenya Docs architecture

## Request flow

1. routes/web.php exposes /docs and /docs/{slug} outside the authenticated application group, with a read-only rate limit.
2. DocsController validates the optional search query and resolves requested articles.
3. DocsCatalog reads explicit metadata from config/docs.php and Markdown from resources/docs/articles.
4. Markdown is converted through Laravel CommonMark with raw HTML stripped and unsafe links rejected. Section headings receive stable page-local IDs and generate the article TOC.
5. Inertia renders the React home or article page inside the standalone Docs layout.

## Content boundaries

- UI components do not own article content.
- config/docs.php contains slugs, titles, excerpts, category membership, tags, related links and publication metadata.
- Markdown files contain the instructional body.
- The catalog uses repository-defined filenames; a route slug is validated and matched against known metadata before a file is opened.
- No new database tables or admin CMS are introduced in this first release.

## Public visibility and authorization

Published Lenya Docs articles are public and do not require login. They must not contain credentials, customer records, internal operational runbooks or secrets. Product actions described in an article remain subject to the live application's authorization and entitlement checks.

## Search

The index page receives article metadata and text from the same source used by article pages. The browser filters that content locally and submits the query through the q URL parameter for sharing and direct navigation.
