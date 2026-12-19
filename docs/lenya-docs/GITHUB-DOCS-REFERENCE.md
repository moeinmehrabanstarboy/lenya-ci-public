# GitHub Docs reference review

Review date: 2026-12-19

Primary reference: https://docs.github.com/

Content-model and authoring references:
- https://docs.github.com/en/contributing/style-guide-and-content-model/about-the-content-model
- https://docs.github.com/en/contributing/style-guide-and-content-model/contents-of-a-github-docs-article
- https://docs.github.com/en/contributing/writing-for-github-docs/best-practices-for-github-docs
- https://docs.github.com/en/contributing/writing-for-github-docs/using-yaml-frontmatter

## Patterns adopted

- Organize subjects into a small number of top-level groups, categories and focused articles; avoid unnecessarily deep navigation.
- Use concise introductions that identify the task and useful search terms.
- Keep a predictable article structure: context, prerequisites, task steps, limitations, troubleshooting and further reading.
- Generate the local table of contents from headings rather than maintaining a second manual list.
- Separate conceptual explanations, procedural guides and reference information according to the reader's goal.
- Use persistent left navigation and a local article outline while preserving responsive navigation on smaller screens.

## Lenya-specific decisions

- The visual system uses Lenya semantic colors, Persian typography and right-to-left layout.
- Public articles are file-backed Markdown with catalogue metadata stored separately from components.
- Only entries marked published and public are exposed; internal engineering notes and private material are excluded.
- Search indexes the same public article body that is rendered to readers.
- Product availability, permissions and provider setup are described from Lenya source routes and authorization boundaries, not inferred from the reference site.

No GitHub brand assets, article text, proprietary implementation or site source code is copied.
