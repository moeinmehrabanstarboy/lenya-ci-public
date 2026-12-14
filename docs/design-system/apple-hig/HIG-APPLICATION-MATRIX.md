# Apple HIG application matrix for Lenya

**Reviewed:** 2026-12-14  
**Scope:** Web SaaS, Persian-first RTL, Laravel/Inertia/React, desktop through mobile.

This matrix translates Apple's current Human Interface Guidelines into testable Lenya product rules. It does not copy Apple's native platform UI or branding. The HIG is the design authority; the GitHub Apple.com design analysis remains secondary.

## Design translation

| Apple HIG area | Lenya application rule | Verification evidence |
|---|---|---|
| Foundations and hierarchy | Every page has a clear title, a visible current context, one primary task, and grouped supporting actions. Use spacing and grouping before adding another card or border. | Page inventory review; screenshot at desktop, tablet and mobile. |
| Layout and adaptivity | Reflow content by available width; preserve task capability instead of hiding features on mobile. Tables may use a labelled horizontal scroller or a purposeful compact row layout. | No unintended horizontal page overflow; all actions remain reachable at 360px, 768px and 1280px+. |
| Navigation | Navigation stays predictable and shallow. The current top navigation and searchable command center remain the main entry point; command shortcuts continue to be derived from the active workspace's capabilities. When a real sidebar layout is used, it belongs on the reading-leading edge. | Route/permission contract tests; keyboard traversal; current-route state; direct URL denial tests. |
| Materials | Prefer opaque, calm surfaces for information, forms, tables and reports. Restrained translucency may be considered only for a navigation/overlay layer when it improves context and contrast. Glass is not a content-card treatment. | CSS scan for broad blur/gradient use; contrast and legibility review. |
| Color | Use neutral surfaces and text as the foundation. Interactive blue has a consistent meaning; success, warning and danger are reserved for real status. Color never carries meaning alone. | Light/dark screenshots; contrast checks; status labels/icons. |
| Typography | Preserve the project font Yekan. Persian text uses comfortable line height; do not apply negative tracking to Persian body text. Financial values and identifiers remain scannable and use tabular alignment where suitable. | Type scale audit; Persian text samples; long-label and large-number screenshots. |
| Right to left | Layout flow and directional navigation adapt to RTL. Use logical CSS properties. Do not mirror logos, photographs, or symbols whose physical meaning must remain fixed. Currency and numeric content must remain unambiguous. | RTL screenshots; icon-direction review; date/currency input tests; keyboard focus order. |
| Motion | Motion is purposeful, short, optional, and never the only source of information. Prefer opacity/transform for state changes and avoid perpetual decorative motion. | Reduced-motion browser emulation; transition review; CPU/FPS sampling on a lower-powered device. |
| Progress and loading | Use content-shaped skeletons when structure is pending, a small spinner for short actions, and determinate progress only when real progress is measurable. Never invent percentages or delay ready content. | Loading-state tests; retry tests; layout-shift screenshots. |
| Accessibility and feedback | Keep visible keyboard focus, semantic names, readable contrast, clear field errors, and explicit status feedback. Preserve keyboard support and restore focus after modal flows. | Keyboard-only workflow; screen-reader name audit; contrast and reduced-motion review. |
| Dark appearance | Every migrated surface and semantic status must retain hierarchy in light and dark themes; never assume dark mode is a color inversion. | Paired light/dark screenshots for each migrated component/page. |
| Privacy and permissions | UI visibility follows server-supplied capabilities; the server remains the authorization boundary. Restricted financial or tenant data must not be sent to an unauthorized client. | Negative role tests; cross-tenant/workspace/branch tests; direct request tests. |

## Existing Lenya navigation contract — must remain intact

The actual default app route uses AppLayout → AppSidebarLayout → AppTopNavigation. The AppSidebarLayout name is historical; it currently renders a top navigation, not AppSidebar.

The top navigation currently provides:
- The dashboard and a small set of featured workspace shortcuts.
- A searchable command center (Ctrl+K) built from the active workspace and server-provided capability flags.
- Tenant switching through /tenant/switch.
- Workspace switching through WorkspaceSwitcher and /workspace/switch.
- A conditional branch-setup guide when a branch-bound destination is selected without an active branch.
- Account actions through UserMenuContent.

Do not replace, flatten, or reconstruct these routes from guessed role names. Keep the existing capability checks such as canReadOperations, canAccessStore, canReadManufacturing, canReadProjects, canViewFinancialAccounts, canViewReports, canViewWorkspaceSettings, canViewBranches, and canViewMembers as supplied. The navigation is a convenience layer, not the authorization system.

## Current implementation slice

The first navigation visual pass replaces decorative gradients, broad blur, and hover lifts with neutral semantic surfaces, explicit active states, clear focus indicators, and reduced-motion-safe transitions. It intentionally does not change route destinations, shortcut filtering, workspace/tenant switching, branch setup, or authentication behavior. Browser and visual acceptance remain pending.

## Official references

- [Apple Human Interface Guidelines — Foundations](https://developer.apple.com/design/human-interface-guidelines/foundations)
- [Layout](https://developer.apple.com/design/human-interface-guidelines/layout)
- [Sidebars](https://developer.apple.com/design/human-interface-guidelines/sidebars)
- [Materials](https://developer.apple.com/design/human-interface-guidelines/materials)
- [Color](https://developer.apple.com/design/human-interface-guidelines/color)
- [Typography](https://developer.apple.com/design/human-interface-guidelines/typography)
- [Right to left](https://developer.apple.com/design/human-interface-guidelines/right-to-left)
- [Motion](https://developer.apple.com/design/human-interface-guidelines/motion)
- [Progress indicators](https://developer.apple.com/design/human-interface-guidelines/progress-indicators)
- [Accessibility](https://developer.apple.com/design/human-interface-guidelines/accessibility)
- [Dark Mode](https://developer.apple.com/design/human-interface-guidelines/dark-mode)
- [WWDC25 — Meet Liquid Glass](https://developer.apple.com/videos/play/wwdc2025/219/) — additional context on keeping glass in the navigation layer and preserving content legibility.
- [Supplementary Apple.com design analysis](https://github.com/VoltAgent/awesome-design-md/blob/main/design-md/apple/DESIGN.md) — secondary reference only.
