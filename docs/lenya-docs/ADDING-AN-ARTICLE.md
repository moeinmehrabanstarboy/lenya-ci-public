# Adding an article

1. Verify the feature against its route, controller, model, UI page and authorization rules.
2. Create a Markdown file in resources/docs/articles using a kebab-case filename.
3. Add its metadata to config/docs.php, including an existing category, excerpt, tags and related slugs.
4. Add the slug to CATEGORY-INDEX.md.
5. Add accurate route and permission notes to FEATURE-COVERAGE.md when coverage changes.
6. Add a feature test for route accessibility and slug resolution when introducing a new route behavior.
7. Review Markdown links and headings, search indexing, RTL, dark mode and mobile reading.
8. Update COVERAGE-STATUS.md and docs/DEVELOPMENT_CHECKPOINT.md.

Only use public information in articles. Do not copy secrets, test credentials or private customer data.
