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
- No admin CMS is introduced in this first release. A small database table stores privacy-preserving article helpfulness feedback.

## Public visibility and authorization

Published Lenya Docs articles are public and do not require login. They must not contain credentials, customer records, internal operational runbooks or secrets. Product actions described in an article remain subject to the live application's authorization and entitlement checks.

## Search

The index page receives article metadata and text from the same source used by article pages. The browser filters that content locally and submits the query through the q URL parameter for sharing and direct navigation.

## Article feedback

- Public article pages accept one helpful/not-helpful vote per article and browser session.
- The server stores only the article slug, vote value and an HMAC fingerprint of the session identifier, protected by the application key.
- Raw session identifiers, account IDs and IP addresses are not stored in the feedback table.
- The feedback endpoint is CSRF-protected by the web middleware and has a limit of 10 votes per browser session per minute, keyed by the same HMAC fingerprint used for the stored vote. The public Docs route group also retains its 120-requests-per-IP-per-minute ceiling. Only published public articles can receive votes.
