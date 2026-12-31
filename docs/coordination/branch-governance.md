# Lenya Branch Governance and Active Workstreams

**Audit date:** 2026-12-13  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Integration branch:** `development`  
**Release branch:** `main`  
**Status:** The standard assistant workstreams plus the owner-assigned Growth, Jack and FAKI workstreams are authorized. Previous source branches remain preserved for audit/recovery.

## 1. Authorized active branches

Only the following branches may receive new assistant development work:

| Assistant | Responsibility | Authorized branch | Current PR |
|---|---|---|---|
| 1 | Payroll, insurance, tax, cheques, bank reconciliation and liquidity | `assistant-1-compliance-operations` | No open PR at audit time |
| 2 | Manufacturing, factory, costing, WIP and project accounting | `assistant-2-manufacturing-costing` | No open PR at audit time |
| 3 | Subscription/billing, loyalty, messaging, APIs and integrations | `assistant-3-billing-customer-ux` | No open PR (PR #68 closed) |
| 3 — Growth | Platform acquisition, campaigns, CRM, analytics, experiments, demos and content | `feature/lenya-growth-platform` | Not opened; owner approval required |
| Owner-directed Growth leads UI | Presentation-only refinement of `/admin/growth/leads` | `feature/growth-leads-layout` | No PR requested |
| Owner-assigned Docs loading UX | Non-blocking public Docs navigation, catalog reuse and scoped validation | `feature/docs-nonblocking-loading` | Merged PR #187 (2026-12-30); source branch preserved |
| Owner-assigned shared date-picker modal UX | Global Persian date/date-time modal overlay across shared form controls, including payroll time entries | `development` (integrated) | Merged PR #195 (2026-12-30); source branch preserved |
| Owner-assigned Liquid Glass calendar redesign | Shared date/date-time modal, dashboard activity calendar and personal-finance calendar surfaces in a coherent Liquid Glass visual system; preserve current behavior and centered modal/backdrop blur | `feature/lenya-calendar-liquid-glass` (owner-assigned 2026-12-30; exact visual scope) | Merged PR #209 (2026-12-31); source branch preserved |
| Owner-directed announcements inbox UI | Stable announcement-card geometry across inbox filters and accessible request state | `feature/announcements-filter-card-stability` | Merged PR #191 (2026-12-30); source branch preserved |
| 4 | Shared operations, Store, Restaurant, Gaming, Hospitality and UX | `assistant-4-operations-vertical-ux-2026-12-10` | Merged PR #105 (2026-12-10) |
| Jack | Lenya Home, specialized business dashboards, owner/operator experiences, and scoped Gaming customer payments | `feature/lenya-business-dashboards-jack` | Not opened; owner approval required |
| FAKI | Lenya AI assistant identity and `/ai` experience continuation, three-mode interaction, reference regression and recovery records | `feature/lenya-ai-experience-faki` | Not opened; owner-assigned 2026-12-13 |\n| Flame AI Assistant | Transparent glyph flame, global AI launcher and flame-aligned `/ai` presentation using existing AI contracts | `feature/flame-ai-assistant` | Owner-assigned 2026-12-16; no PR requested |
| Fakap | Workspace families, shared pricing/subscriptions, entitlements, billing lifecycle and unified workspace dashboard | `feature/lenya-pricing-dashboard-fakap-2026-12-13` | Not opened; owner approval required |

The four workstream branches are distinct and must not be used by another assistant.

The former Assistant 4 branch `assistant-4-operations-vertical-ux` is frozen and preserved. PR #67 is closed without merge. Its unique work is not assumed integrated; it requires selective review before any future integration.

## 2. Frozen branches

Every branch in this repository other than the authorized branches above, the exact owner-assigned `feature/lenya-growth-platform`, `feature/lenya-business-dashboards-jack`, `feature/lenya-ai-experience-faki` branches, `development`, and `main` is **FROZEN / NOT AUTHORIZED FOR NEW DEVELOPMENT**.

This includes (but is not limited to) branches with prefixes/names such as:
- `ai-*`
- `another-ai`
- `assistant-*` other than the four exact authorized branch names
- `feat/*`, `feature/*`, `fix/*`, `ci/*`
- `integration/*`, `review/*`, `verify/*`, `workspace/*`, and `workspace-validation/*`

Do not:
- check out a frozen branch to continue feature work;
- commit or push new work to a frozen branch;
- create a new PR from a frozen branch without explicit coordinator reassignment;
- assume a branch is complete merely because its PR is closed or its name sounds historical.

If new work is assigned, use the exact authorized branch in this registry. If a new branch is genuinely required, the coordinator must first update this registry and `AGENTS.md`.

## 3. Known completed/integrated legacy work branches

At the 2026-12-06 audit, comparison against `development` reported zero commits ahead for these older assistant branches, meaning their branch history was already contained in `development`:

- `assistant-1-payroll-tax-banking`
- `assistant-2-manufacturing-project-accounting`
- `assistant-2-finance-billing`
- `assistant-3-customer-data-integrations`

These are historical source refs, not active work branches. Preserve them as audit/recovery history.

## 4. Frozen branches that are not confirmed complete

Some non-active branches still contain unique commits or have diverged from `development`. They are frozen, but must not be labelled complete or deleted without an explicit review. Examples confirmed during the audit:

- `assistant-1-platform-security-ci` — 17 commits ahead and 2,525 behind the audited `development` baseline.
- `assistant-3-specialized-backend` — 91 commits ahead and 2,525 behind the audited `development` baseline.
- `assistant-4-vertical-ux` — 42 commits ahead and 2,525 behind the audited `development` baseline.
- `assistant-4-operations-vertical-ux` — 328 commits ahead and 920 behind current `development` HEAD `64c64926935b51bbe4928724ed3ee0f4deb4f3af`; PR #67 is closed and unmerged. Preserve its unique commits for coordinator review.

Their unique work must be reconciled by the coordinator before any future integration decision. Do not resume work on them.

## 5. Pull request state — 2026-12-10

- PR #67 — former Assistant 4 branch `assistant-4-operations-vertical-ux` → `development`: **closed, not merged**.
- PR #68 — former Assistant 3 branch `assistant-3-billing-customer-ux` → `development`: **closed, not merged**.
- PR #105 — current Assistant 4 branch `assistant-4-operations-vertical-ux-2026-12-10` → `development`: **merged** on 2026-12-10 by merge commit `64c64926935b51bbe4928724ed3ee0f4deb4f3af`.

Closed PRs do not imply their source branches are integrated. PR #105 is the exception documented above: its source was reviewed, exact-head CI passed, and the owner explicitly approved its merge. Preserve all source histories.

## 6. Meaning of "frozen" and branch retention

Git branches do not have an Open/Closed state like pull requests. In this repository, **FROZEN** is the governance status that means no new development is permitted on that ref.

This freeze is recorded in repository instructions and this registry. It is not a GitHub server-side write lock. The available repository connection did not expose a branch-protection/ruleset operation, so no technical push restriction is claimed.

Do not delete, force-push, rename, or rewrite any frozen branch. Preserve all unmerged and diverged work until it has been reviewed and explicitly dispositioned by the project owner. A branch may be considered integrated only after comparison confirms it has no unique commits relative to `development`; a closed PR alone is not sufficient proof.

## 7. Required start-of-task procedure

Every assistant must:

1. Read `AGENTS.md` and this file before touching Git.
2. Confirm its assigned responsibility and exact authorized branch.
3. Confirm the current remote branch head and compare it with `development`.
4. Refuse to continue on any frozen branch; report the mismatch and ask the coordinator for reassignment.
5. Keep all changes within its assigned branch and open/update a PR to `development` when appropriate.
6. Maintain its durable progress/recovery checkpoint after each logical step.

**Owner-controlled release boundary:** `main` remains protected from assistant development. No assistant may merge to or push to `main`.

## 8. One-time coordinator integration exception — Self-TSP (2026-12-08)

At the project owner's request to reconcile all non-AI branches into `development`, the coordinator created `coordinator/moadian-development-reconciliation-2026-12-08` from development HEAD `809db4b57c62fabd4b1579e72e5e9a31207a279a`. Its sole purpose is to construct and validate a reconciled Self-TSP integration candidate from PR #71. It is not an active assistant feature branch and must not be used for ongoing development. The source branch `assistant-1-moadian-self-tsp` remains preserved and frozen. The candidate must not be merged until exact-HEAD CI passes; any accepted changes go only to `development`. `main` remains untouched. External protocol conformance and production key/provider approvals remain separate blockers; sending defaults stay disabled.

## 9. One-time Lenya AI integration staging exception

The project owner authorized the coordinator to complete and integrate the four-assistant Lenya AI system into `development`. Because the historical source candidate `coordinator/ai-integration-final-2026-12-10` is highly divergent from the current integration branch, it must not be merged directly.

The safe staging branch is `coordinator/ai-development-integration-2026-12-10`, created from the verified `development` baseline `e8a458e96ed9d49595469aaa0a87c5961a044729`. The coordinator selectively transfers the AI implementation and reconciles shared configuration while preserving all newer non-AI `development` files. Its scope is limited to this one-time AI reconciliation, validation, and a reviewed PR into `development`.

The source candidate `coordinator/ai-integration-final-2026-12-10`, PR #102, PR #90, PRs #80/#81/#83/#84/#91, and all assistant source/verification branches remain preserved as historical audit/recovery refs. No frozen branch is to be deleted, rewritten, renamed, or force-pushed. The staging branch is not a general-purpose assistant workstream and should be frozen after the integration decision.

Exact-head CI and security checks must pass on the staging PR before merging to `development`. Do not directly push to `development`. The `main` branch remains untouched until the project owner completes local acceptance and separately authorizes a release.


## 10. Owner-authorized coordinator workstream — free AI API failover (2026-12-10)

The project owner authorized a one-time coordinator branch `coordinator/ai-api-integration` from development HEAD `114676cdbe79107f31391b4c2a82cf210fccff53`. Its sole scope is implementing an AI API runtime that can rotate/fail over through configured free-tier model endpoints while preserving the existing Ollama runtime for private/on-premise deployments and maintaining current AI features (streaming, tool previews/approval, memory/knowledge, workspace isolation and voice boundaries).

Provider free-tier quotas, supported models, pricing and terms change frequently. The implementation must not claim unlimited or permanently free service, must not silently route to paid models, and must allow operators to configure only providers/endpoints they have approved. API keys are deployment secrets and must not enter source control. Exact-head tests, security checks and a reviewed PR are required before integration into development. `main` remains untouched; preserve and freeze this branch after the integration decision.


## 11. Owner-directed Ollama AI continuation on development (2026-12-10)

The project owner explicitly instructed the coordinator to continue the original Lenya AI product roadmap directly on development, using Ollama as the local inference runtime. This specific authorization supersedes the older staging-only rule for this Ollama completion workstream.

Scope and boundaries:
- Direct commits are permitted only on development for the approved Lenya AI roadmap.
- Keep the work local-first and do not route production prompts, workspace data, or private conversations to external AI APIs.
- Preserve existing assistant ownership boundaries, historical branches, and all frozen refs.
- Do not delete, rename, force-push, or rewrite existing branches.
- main remains untouched until the owner completes local acceptance and separately authorizes a release.
- Maintain the durable progress checkpoint at docs/ai-execution/OLLAMA-COMPLETION-CHECKPOINT.md.

## 12. Owner-assigned Assistant 3 Lenya Growth workstream (2026-12-11)

The project owner explicitly assigned Assistant 3 to the Lenya Growth platform workstream on `feature/lenya-growth-platform` in this repository. This is a narrow exception to the general freeze of `feature/*` branches, and it applies only to this exact branch and Growth scope.

Scope: platform-level Growth acquisition and landing pages, lead CRM, campaigns and auditable spend, analytics and attribution, A/B experiments, synthetic demos, content/versioning/media workflows, and the isolated Growth Marketing Agent. Growth must remain separate from customer Tenant/Workspace ownership. Platform administration must use the explicit immutable user-ID allowlist; public tracking must remain pseudonymous and minimized; demo data must remain synthetic; Marketing Agent must not publish, send messages, mutate customer data, or invoke external side effects without a separately approved human workflow.

Keep all new work on `feature/lenya-growth-platform`. Do not push directly to `development` or `main`, do not merge any branch, and do not open a non-draft integration PR until the owner authorizes that step. Preserve all branch histories. Maintain `docs/growth/DEVELOPMENT_STATUS.md` as the recovery checkpoint and update it after each logical slice. The branch currently diverges from `development` by two unrelated WAMP/Assistant 4 commits; do not import those commits into Growth without a deliberate, conflict-checked review.


## 13. Owner-assigned Jack business dashboards workstream (2026-12-12)

The project owner explicitly assigned Jack to `feature/lenya-business-dashboards-jack` for the unified Lenya Home and business-specific dashboards mission. This is a narrow exception to the general freeze of `feature/*` branches and applies only to this exact branch and scope.

Scope: reposition the central dashboard as Lenya Home/workspace center; provide direct, permission-checked entry to specialized control-center dashboards for Gaming, Hospitality, Restaurant/Cafe, and Store; build role-aware owner/operator experiences; and separate limited Gaming customer invoice payment from aggregate finance visibility and finance management. Preserve existing capabilities and tenant/workspace/branch isolation.

Keep all work on `feature/lenya-business-dashboards-jack`. Do not push directly to `development` or `main`, do not merge any branch or PR without explicit owner approval, and preserve all existing branches and unmerged PRs. Maintain `docs/coordination/jack-business-dashboards/STATUS.md` and `CHECKPOINT.md` after each logical step. This branch is owner-authorized and no longer falls under the general frozen `feature/*` rule for the exact scope above only.


## 14. Owner-assigned Juliet Lenya AI Experience workstream

The project owner explicitly assigned Juliet to the visual and interaction redesign of the existing Lenya AI page on `feature/lenya-ai-experience-juliet`. This is a narrow exception to the general freeze of new `feature/*` branches and applies only to this exact branch and scope.

Scope:
- Faithfully reproduce the owner-provided visual reference on `/ai`, preserving its identity, face, composition, colors, layout, panel placement and visual hierarchy.
- Retain and integrate the existing AI backend, chat/history APIs, local ASR/TTS adapters, persistent voice transport, authentication, authorization and workspace isolation; do not build parallel implementations.
- Deliver the three agreed experiences: Text Chat, Voice Message (no visible transcript or assistant answer text; retain playable assistant audio in history), and turn-based Live Voice (audio-only UI, no visible transcript).
- Use an optimized static image base plus SVG/CSS for motion and effects. Avoid heavy 3D rendering and idle animation.
- Add reference-image provenance, measured layout specification, screenshot capture, overlays/difference reports and visual-regression acceptance.
- Preserve responsive behavior, accessibility, reduced-motion support and resource cleanup.

Branch and integration boundary:
- All Juliet development belongs exclusively on `feature/lenya-ai-experience-juliet`.
- The branch was created from the verified `development` commit `1a055fb3b576d4f8981b8d3f47810f20e152dc8a`.
- Do not commit directly to `development` or `main`; use a reviewed PR to `development`.
- Do not merge any PR without explicit owner approval.
- Preserve all existing branch refs and PRs. No force-push, deletion, rename or history rewrite.
- Keep `main` untouched until the owner's local acceptance and separate release approval.
- Maintain durable mission records under `docs/ai-execution/juliet/`, including a precise resume checkpoint after each logical implementation step.

This exception does not authorize Juliet to change unrelated AI runtime behavior, other assistants' workstreams, Lenya Growth, Jack's dashboards, provider pricing/credentials, or product operations beyond the approved three interaction experiences.


## 15. Owner-assigned FAKI Lenya AI Experience workstream (2026-12-13)

The project owner assigned FAKI to continue the Lenya AI experience on `feature/lenya-ai-experience-faki`, created from the verified `development` HEAD `15092388a9464a4b58dc6d9e97e67c75087ace08`. This is a narrow exception to the general freeze of `feature/*` and applies only to the FAKI assistant identity and existing `/ai` experience.

Scope:
- Preserve the approved 1680×936 Lenya AI reference and its original character, crop, panel geometry, colors, lighting and composition.
- Keep Lenya as the product/brand identity and FAKI as the assistant's name.
- Preserve the integrated Text Chat, Voice Message and turn-based Live Voice behavior; audio privacy; authenticated history; workspace/tenant authorization; and existing backend/API contracts.
- Do not introduce paid AI APIs, broad runtime rewrites, unrelated dashboard changes or unapproved external dependencies.
- Maintain `docs/ai-execution/faki/` recovery records and FAKI-specific browser/visual validation.

The earlier Juliet experience was integrated into `development` through merged PR #132. Its branch is historical and is not authorized for further development. Preserve its branch, PR and original asset. The FAKI reference folder contains a byte-identical Git blob copy of the same original reference; neither copy may be recompressed or replaced.

Keep all new FAKI changes on `feature/lenya-ai-experience-faki`. Open a reviewed PR to `development` only after exact-head checks pass; the owner-authorized mission permits integration into `development` after all acceptance criteria are met. Do not push to or merge into `main`. Preserve all existing branches and pull-request histories, and never force-push or rewrite history.


## 16. Owner-assigned Fakap workspace pricing and dashboard workstream (2026-12-13)

The project owner explicitly assigned Fakap to `feature/lenya-pricing-dashboard-fakap-2026-12-13`, created from verified `development` HEAD `15092388a9464a4b58dc6d9e97e67c75087ace08`. This is a narrow exception to the general freeze of new `feature/*` branches and applies only to this exact branch and scope.

Scope: shared pricing/subscriptions and Entitlements across commercial, industrial and contracting workspace families; permanent personal workspace provisioning and isolation; payer-owned quota accounting; archived-workspace quota treatment; safe upgrade/downgrade; unified workspace dashboard and onboarding; and RTL subscription UX. The existing Tenant-owned Subscription architecture and shared payment/ledger services are authoritative; no parallel billing account or ledger may be introduced without evidence that the existing model cannot represent payer ownership. Keep current OrganizationBusinessType values and all existing business verticals. The `/ai` page, Juliet's workstream, and Jack's role-specific vertical dashboards are out of scope.

Keep all work on the exact branch above. Do not commit directly to `development` or `main`; create a reviewed PR to `development` after exact-head validation. Do not merge without explicit owner approval. Preserve every existing branch and PR. Maintain durable records in `docs/coordination/fakap-workspace-pricing-dashboard/` and update the precise recovery checkpoint after every logical implementation step.


## 18. Owner-directed Apple HIG redesign continuation directly on development (2026-12-14)

The project owner explicitly directed that the product-wide Lenya Apple HIG redesign continue directly on `development`, and the attached execution mandate confirms this target. This is a narrow owner-authorized supersession of the prior branch/PR route for this workstream only. Keep all further Apple HIG UI, design-system, inventory, test and checkpoint changes on `development`; do not commit additional mission work to the historical source branch `feature/lenya-apple-hig-design-system-2026-12-13`. Preserve that source branch and its commit history as audit/recovery material. Do not merge any branch or PR. Never modify `main`. Maintain `docs/DEVELOPMENT_CHECKPOINT.md` as the root recovery source and keep the design-system mission records under `docs/design-system/apple-hig/` synchronized.


## Owner-assigned Flame AI Assistant workstream (2026-12-16)

The project owner explicitly assigned the Flame AI visual assistant workstream to `feature/flame-ai-assistant`, based on the latest `development` branch. This is a narrow exception to the general frozen-`feature/*` rule and applies only to the new Flame visual identity, global floating launcher, and its presentation on `/ai`.

Scope:
- Use the owner-provided `glyph_flame_energy_orbit_gentle_wakeup.html` as the visual source of truth; preserve the transparent glyph flame, gentle sleeping/waking eyes, travelling energy orbit, delayed halo, and voice-wave microphone.
- Integrate the flame with the existing authenticated Lenya AI interfaces and existing chat, history, tools, memory, voice and workspace authorization; do not create a parallel AI runtime.
- Keep microphone activation explicitly user-initiated and preserve existing local-first voice and audio privacy behavior.
- Keep the work visually scoped to the AI launcher and AI experience. Do not modify unrelated application icons or other assistant workstreams.
- Maintain `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md` and the root `docs/DEVELOPMENT_CHECKPOINT.md` on this workstream branch.

Keep all new work on `feature/flame-ai-assistant`. Do not push commits directly to `development` or `main` for feature implementation. Do not open or merge a PR unless the owner explicitly requests the next integration step. Preserve all existing branch histories, including `feature/lenya-ai-experience-faki`. Never force-push, rewrite history, delete branches, commit secrets, or change unrelated workstreams.


## Owner-assigned David guest lifecycle workstream (2026-12-16)

| David | Hospitality reservation, check-in, stay extension, folio settlement and guest check-out lifecycle | `feature/reservation-checkin-checkout-lifecycle` | Merged into `development` (2026-12-17; merge `3f6ae81d`) |

## David lifecycle integration result (2026-12-17)

The owner explicitly authorized and completed a direct two-parent merge of `feature/reservation-checkin-checkout-lifecycle` into `development` at `3f6ae81d42145e1f4b211dde3770d4eb9fe556bd`. The source feature branch is preserved at `9f1f5f5e054eb4d7d49c2ff343df5a689a671028` for audit/recovery. The merge retained both independent sections of `docs/DEVELOPMENT_CHECKPOINT.md` (David lifecycle and development performance baseline). No change was made to `main` (`6f878f5185a94fc7e0757593202f8948fccdd7bd`). The merged code's required CI passed on application-code SHA `f38aa2e35b46508680c2b7d0607a30395669c05f`; local WAMP/browser acceptance remains outstanding.

The owner explicitly authorized this exact branch from `development` HEAD `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`. This narrow exception permits only reservation confirmation/readiness, check-in, active-stay and due-for-checkout status, stay extension history and pricing, folio pre-checkout settlement, audited final checkout, room/housekeeping transition, and their tests/documentation. Continue only on `feature/reservation-checkin-checkout-lifecycle`. Do not modify `development` or `main`, do not create/merge a PR without a separate explicit request, and preserve all payment/guest history. Maintain the root and workstream checkpoints. No branch deletion, force-push or history rewrite is permitted.


## 17. Owner-assigned Choslo reservation booking wizard workstream (2026-12-17)

The project owner explicitly assigned Choslo to `feature/reservation-booking-wizard`, created from verified `development` HEAD `cad7bb05e3c98a4560d5e224953330982dc0d569`. This is a narrow exception to the general freeze of new `feature/*` branches and applies only to the user-facing Hospitality booking-creation journey.

Scope and boundaries:
- Deliver a five-stage, responsive reservation wizard: Jalali range calendar; guest count plus currently supported one-room/one-rate selection; reserver contact details; review with server-backed availability/rate and clearly identified price estimate; and success confirmation.
- Reuse the current Hospitality availability endpoint and `HospitalityService::createReservation`. Keep its tenant/workspace/branch scoping, rate validity, occupancy, date checks, lock ordering, half-open overlap protection, exact-decimal server price calculation, ledger permissions, payload hash and idempotency enforcement.
- Respect current data-model capability: one `guest_count`, one room and one rate per reservation. Do not fabricate children ages, separate adults, additional rooms, room categories or price data not supported by the domain.
- Keep sensitive personal information in component memory only; never put it in query strings, local storage or logs. Keep the existing single-form UI behind a secondary disclosure until the wizard has passed validation.
- Maintain `docs/reservation-booking-wizard/DEVELOPMENT_CHECKPOINT.md` and update `docs/DEVELOPMENT_CHECKPOINT.md` on each logical implementation slice.

The owner explicitly authorized integration of `feature/reservation-booking-wizard` into `development` on 2026-12-17. After integration, follow-up implementation and fixes for this workstream must be made only on `development`. The original feature branch is preserved for audit/recovery. Keep `main` untouched; never force-push, rewrite history, delete branches, commit secrets or modify unrelated workstreams.


## Monica user activity calendar integration — 2026-12-19

The owner explicitly authorized integration of `feature/github-style-user-activity` into `development`. PR #169 is the integration vehicle. The reconciliation retains the latest development dashboard IntersectionObserver/reveal implementation and CoreWorkspace regression contract, while bringing forward the private audit-backed UserActivity calendar, timezone preference, migration/backfill, API, Persian UI and dedicated tests. After successful merge, the source feature branch remains preserved for audit/recovery and all future work continues only on `development`. `main` is not a target and remains untouched.


## Owner-assigned Jozi Flame Living Avatar Visi workstream (2026-12-19)

The owner-provided Jozi mission explicitly assigns the Visi-based Flame Living Avatar implementation to `feature/flame-living-avatar-visi`, created from the verified `development` head `5025b7206f11cd52b054680de421aea2e1bd0200`. This is a narrow exception to the frozen-`feature/*` rule and applies only to the Flame avatar engine and its integration with the existing Flame launcher and `/ai` experience.

Scope and boundaries:
- Make `FlameLivingAvatar` the primary presentation; keep the existing Canvas Flame only as a compatibility fallback when WebGL/package/render initialization fails.
- Use the existing Flame/Lenya chat, workspace authorization, server-side tools, voice capture, playback and output analyser. Visi does not capture audio, make model calls or execute tools.
- Keep activity/status derived from real application lifecycle events. Do not let model-supplied presentation or emotion values forge the success/failure of a business operation.
- Keep Visi expression tooling unregistered until it can be exposed through the server-authorized tool registry and schema pipeline without client-side privilege escalation.
- Maintain the mission and root checkpoints on this branch.

All new work belongs only on `feature/flame-living-avatar-visi`. Do not push commits to `development` or `main`. The owner explicitly forbids creating a Pull Request or performing a merge, rebase or synchronization as part of this mission. Preserve this branch and all other source histories; no force-push, branch deletion or history rewrite.


## 18. Owner-re-authorized Assistant 3 Identity and Access Governance workstream (2026-12-23)

The project owner explicitly re-authorized Assistant 3 to continue the identity, Workspace RBAC, permission governance, ownership transfer, membership lifecycle, Workspace archive/restore and account-deletion review mission on the exact existing branch `feature/lenya-identity-access-governance-v5`. This is a narrow exception to the general frozen-`feature/*` rule and applies only to this branch and this mission.

- Continue from the existing branch history; do not create a replacement branch or rewrite existing commits.
- Keep all mission changes and checkpoints only on `feature/lenya-identity-access-governance-v5`.
- Do not merge, rebase, cherry-pick or synchronize with `development` or any other branch as part of this mission. Record divergence and integration risks for coordinator review.
- Do not write to `development` or `main`; do not open a PR or merge without a separate explicit owner request.
- Keep irreversible account deletion/anonymization disabled until retention and shared-data ownership policies receive explicit product/legal approval.
- Maintain `docs/IDENTITY_ACCESS_GOVERNANCE_CHECKPOINT.md` and update `docs/DEVELOPMENT_CHECKPOINT.md` on this branch after every logical implementation/validation slice.
- Preserve all existing branch refs and PR history; never force-push, delete, rename or rewrite history.


## Assistant 3 Identity and Access Governance integration authorization — 2026-12-24

The project owner explicitly authorized integration of `feature/lenya-identity-access-governance-v5` into `development` on 2026-12-24. PR #177 is the reviewed integration vehicle. This supersedes the earlier prohibition on synchronization for this exact, one-time integration only; it does not authorize any other feature branch or a change to `main`.

- Preserve the original feature branch and its complete commit history for audit/recovery.
- Reconcile the eleven overlapping files while retaining the latest `development` UX, notification, announcement, PWA and AI behavior.
- Do not merge until the PR's exact-head checks and required security/quality workflows have been evaluated.
- After acceptance, further identity/access-governance fixes belong on `development` unless the owner explicitly reassigns the workstream.
- Linked-account erasure/anonymization and permanent Workspace deletion remain blocked pending approved retention and shared-data ownership rules.

## Owner-assigned Assistant 4 Financial, Commercial, Integrations and Platform workstream (2026-12-21)
The project owner explicitly authorizes the new branch `feature/lenya-financial-commercial-platform`, created from the exact `development` HEAD `abdd55484c8502d63508554e6a93f324cce50d04`. This is a narrow superseding exception to the frozen-branch rule, applicable only to this Assistant 4 mission:
- Financial reconciliation and reporting, receivables/payables, cheques, financial reversals and multi-currency policy.
- Commercial orders, pricing, discounts, stock/cash concurrency and accounting integration.
- External import/export adapters, webhook reliability, email/SMS adapter contracts and integration health.
- Platform workspace capacity/usage, subscriptions/entitlements, audit/retention and organization-account administration.
All work must remain on `feature/lenya-financial-commercial-platform`. Do not modify `development` or `main`; do not merge, rebase, cherry-pick, force-push, rewrite or delete any existing branch. PR creation is allowed only when the work is ready for review; merging requires separate explicit owner approval. Reuse existing domain services and ledgers, enforce tenant/workspace/branch authorization in backend code, never invent external provider contracts or claim live connectivity without credentials and verification, and maintain `docs/FINANCIAL-COMMERCIAL-PLATFORM-CHECKPOINT.md` on this branch.

## Owner-assigned Growth leads visual-layout workstream (2026-12-30)

The project owner explicitly assigned the isolated `/admin/growth/leads` presentation refinement to the new branch `feature/growth-leads-layout`, created from the verified `development` HEAD `98bc62282851a657c734dea89bfe87ba4d12a34a`. This is a narrow superseding exception to the frozen-`feature/*` rule and applies only to this page's visual/layout scope.

Scope:
- Establish comfortable whitespace, clear visual hierarchy and consistent spacing across the leads CRM page.
- Replace the compressed eight-column Kanban grid with readable, consistently sized lanes and lead cards; retain horizontal scrolling where needed.
- Improve card surfaces, form-control sizing, reminders, filters, pagination and list-view density across RTL and responsive breakpoints.
- Preserve all CRM data, routes, permissions, server-side validation, pagination, drag-and-drop, bulk actions, assignment, follow-up reminders, and immutable payment/refund ledger behavior.
- Do not change backend logic, database schema, business rules, API payloads, or unrelated Growth pages.

Keep all implementation, focused frontend contracts and the recovery checkpoint only on `feature/growth-leads-layout`. Do not commit directly to `development` or `main`; do not merge, rebase, cherry-pick, synchronize, or open a PR without a separate explicit owner request. Preserve all existing branch histories and keep `main` untouched.

## Owner-assigned Growth Agent non-blocking waiting experience (2026-12-30)

The project owner explicitly assigned the isolated waiting-state and interaction refinement for `/admin/growth/agent` to `feature/growth-agent-nonblocking-wait`, created from development HEAD `d2a00901e27ed4d6d4bdcab408e4060d1c46102e`.

Scope is limited to the Growth Agent page experience: provide a clear, accessible, animated but non-modal activity indicator while analysis is processing; show elapsed time without inventing a completion percentage; keep the prompt editable and the rest of the page interactive; prevent duplicate submissions while one request is active; respect reduced motion and RTL. Preserve the existing POST route, controller, aggregated-data privacy boundary, AI runtime, response contract and audit behavior. Do not add polling, background jobs, external providers, persistent prompt storage or new agent capabilities.

Keep all implementation, focused tests and recovery records on `feature/growth-agent-nonblocking-wait`. Do not commit to `development` or `main`; do not merge, rebase, cherry-pick, synchronize or open a PR unless the owner explicitly requests that exact next action. Keep `main` untouched and preserve all existing branches. Maintain `docs/growth/AGENT_NONBLOCKING_WAIT_CHECKPOINT.md` and append a concise, accurate entry to `docs/DEVELOPMENT_CHECKPOINT.md` on this branch.


## Owner-assigned public Docs loading experience (2026-12-30)

The project owner requested the isolated `/docs` loading experience on `feature/docs-nonblocking-loading`, created from verified `development` HEAD `b45f201d5e6fccb89501002454bf9d4166d5cb06`.

- Provide a delayed, accessible non-modal navigation status and a restrained route-entry transition for Docs-only Inertia visits. Keep the existing page readable and interactive while the next article loads; never invent a percentage or introduce a blocking overlay.
- Reduce repeated Markdown/file processing within a request and avoid sending unused full-text article search data to the article page. Preserve the public search page's searchable content and all article metadata/links.
- Preserve public read access, routes, session-fingerprinted feedback, Markdown HTML/link sanitization, RTL, keyboard behavior, responsiveness, and reduced-motion.
- Keep implementation, focused tests and recovery records only on this branch. Do not modify `development` or `main`; do not open a PR or merge/rebase/cherry-pick/synchronize without separate explicit authorization. Preserve all other branch histories.
- Maintain `docs/docs-loading-experience/DEVELOPMENT_CHECKPOINT.md` and append accurate progress to the root checkpoint after each logical slice.


## Public Docs loading experience integration — 2026-12-30

- PR #187, `feature/docs-nonblocking-loading` → `development`, was explicitly authorized by the project owner and merged using a normal merge commit.
- Merge commit: `68abf6b44039b71b506da94ab500e07fc2071fe4`; first parent (development before merge): `8d1926e4032d54fe68547ce5e6aa6b07a80e73ed`; second parent (final feature head): `e08ef5b16576e141e9fd5a084f95122127fe69d0`.
- Keep `feature/docs-nonblocking-loading` at `e08ef5b16576e141e9fd5a084f95122127fe69d0` as preserved source/audit history. Do not delete or rewrite it.
- `main` remained unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- Exact feature-head validation: Docs Feature tests 12 passed / 319 assertions; Docs frontend contracts 9 passed; Docs browser/responsive/accessibility tests 7 passed; Pint passed all 3 changed Docs PHP files; Docs browser workflow, dependency audit and security check succeeded.
- Broader CI also reported unrelated baseline issues: malformed regex in `tests/Frontend/Dashboard/personal-profile-contract.test.mjs` and `tests/Frontend/Financial/money-input.test.mjs`; Pint findings in `app/Http/Controllers/Payments/StripeWebhookController.php`, `app/Services/Payments/VandarSubscriptionBillingService.php`, `routes/console.php` and `tests/Feature/Payments/VandarSubscriptionBillingTest.php`. None of these files is part of PR #187.
- Full repository SQLite and MySQL suites were still running at merge time. Their post-merge development workflows were queued/in progress at the latest observation; no result is claimed until their exact commit run completes.


## Owner-authorized personal dashboard layout integration (2026-12-30)

The project owner explicitly authorized integration of `feature/dashboard-layout-experience` into `development` via PR #188. The change is restricted to personal dashboard card ordering, half/full width controls, pointer/touch interaction, animation and responsive card content. Preserve the current development branch's Docs loading experience, its checkpoints, governance entries and all unrelated files. Use a normal merge commit; keep `main` untouched. No future merge, rebase, cherry-pick, branch deletion or additional PR is authorized by this instruction.


## Owner-directed announcement inbox card stability (2026-12-30)

The project owner authorized the focused announcements inbox layout fix on
`feature/announcements-filter-card-stability`, created from development HEAD
`27571283c722c3f772bd6a4264f29f52534d015d`. Scope is limited to keeping announcement cards visually stable
when switching the `all`, `unread`, and `archived` views, while exposing
accessible filter-request state. Preserve recipient scoping, filters, pagination,
read/archive actions, content and localization. Keep the source branch for
review and recovery. Do not merge, rebase, cherry-pick, synchronize or open a PR
unless the owner explicitly requests that next step. Keep `main` untouched.


## Owner-authorized announcement inbox integration completed (2026-12-30)

The owner explicitly requested integration of `feature/announcements-filter-card-stability` after the isolated implementation was reviewed. PR #191 was merged into `development` using GitHub's normal merge operation; merge commit `cf3951db9e5191c0a7125f04fc69f492ff5fd886`. The source branch remains preserved at `ccf93f45737af6b5ca8ce6303e400ca50534de3b`. The earlier instruction to obtain a separate authorization was satisfied by this explicit owner request; no additional branches or PRs are authorized. Keep `main` untouched.


## Owner-directed announcements inbox filter/card stability — integration verified (2026-12-30)

- Pull request [#191](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/191) is closed and merged into `development`.
- Merge commit: `cf3951db9e5191c0a7125f04fc69f492ff5fd886`.
- Merged source head: `ccf93f45737af6b5ca8ce6303e400ca50534de3b`; source branch remains preserved for audit/recovery.
- The feature is no longer an active branch exception. Follow-up implementation belongs on `development` unless explicitly reassigned.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.


## Shared Persian date-picker modal — integrated (2026-12-30)

The owner explicitly authorized integration of `feature/global-date-picker-modal` into `development`. Shared Persian date/date-time inputs now open the existing fixed, body-level modal by default instead of an in-card popover. The payroll time-entry date field is covered by a focused regression contract. The source branch remains preserved for audit/recovery, and follow-up work belongs on `development`. `main` remains untouched.


### Shared Persian date-picker modal — PR #195 integration record

- PR #195: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/195 — **closed and merged** into `development`.
- Merge commit: `441056f82d6b9b69e902de0149cc7fff2cfdf39f`.
- Source branch `feature/global-date-picker-modal` remains preserved at `e459f5d334270b3df94560ddb2ef99978480ae67`.
- All follow-up implementation belongs on `development`.
- `main` remained `0339f608ea3055254128e7008210a1311838a14d`, unchanged.


| Owner-directed compact page-context navigation | Shared compact title/description/back/action context across 107 authenticated page files; preserve workspace controls, breadcrumbs, responsive and RTL/LTR behavior | `development` (integrated) | Merged PR #196 (2026-12-30); source branch preserved |
## Owner-directed compact page-context navigation — PR #196 integration record
- PR #196: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/196 — merged into `development`.
- Source branch: `feature/compact-page-context-navigation`; preserve at its final merge head for audit/recovery.
- Follow-up work belongs on `development`; `main` remains untouched.


## Owner-directed page-context action dropdowns (2026-12-30)

The project owner assigned the shared authenticated page-context action presentation to `feature/page-context-action-dropdowns`, created from the verified `development` HEAD `4b2bb3cabc07c18df118756c08ec1d92ac9939c8`.

Scope:
- Keep the existing shared app navigation/context row sticky during page scroll; retain its three-zone title, back action, workspace switcher and breadcrumb layout.
- Move page-provided `PageContextHeader.actions` into one compact trigger with an accessible dropdown panel. The panel presents available controls on a single horizontal row with responsive horizontal scrolling, hover/click reveal, graceful fade/slide dismissal, outside-click and Escape handling.
- Preserve all child action handlers, forms, search/filter state, links, permissions, current routes, RTL/LTR, keyboard access, reduced-motion and existing page-level fallback behavior.
- Limit code and tests to shared page-context navigation, the new disclosure component, its focused contracts and this workstream's records. No backend, route, schema or business-logic changes.

Keep all implementation on this exact branch. Do not modify `development` or `main`; do not open a PR, merge, rebase, cherry-pick or synchronize without a separate explicit owner instruction. Preserve every existing branch and PR. Maintain `docs/page-context-action-dropdowns/DEVELOPMENT_CHECKPOINT.md` with exact commits, changed files and test outcomes.


## Owner-authorized page-context action dropdowns — integration authorized (2026-12-30)

- The owner explicitly authorized integration through PR #202 into `development`.
- Feature source head: `76267d103ab3c4dae8b19d706f9ee9bf827a71d5`; merge is being recorded as a two-parent commit with the current development head `d0454947999f2801133e11a286a5ca024f7c3325` as first parent.
- Preserve `feature/page-context-action-dropdowns` as an audit/recovery branch; follow-up work belongs on `development`.
- The final merge commit SHA and exact CI observations are recorded in `docs/DEVELOPMENT_CHECKPOINT.md` and the workstream checkpoint after the ref update.
- `main` remains untouched.


## Owner-directed page-context action dropdowns — integration completed (2026-12-30)

- PR #202 merged into `development` at merge commit `46602424ef349c7cbbe8d113a126cb8660e1a23c`.
- Source branch `feature/page-context-action-dropdowns` is preserved at `76267d103ab3c4dae8b19d706f9ee9bf827a71d5` for audit/recovery; it is no longer an active workstream. Follow-up work belongs on `development`.
- A documentation-only reconciliation was recorded after the merge. Current development HEAD at that checkpoint: `843a3b94bc6545c179e40cda92f4f847b737da37`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.


### Page-context action dropdowns — CI status refresh (2026-12-30)

- PR #202 merge commit `46602424ef349c7cbbe8d113a126cb8660e1a23c`; Oxfmt follow-up `843a3b94bc6545c179e40cda92f4f847b737da37`.
- Formatting run and format validation succeeded. Dependency audit succeeded on the merge commit and Oxfmt head.
- Full Tests, MySQL and the UX/workspace/Settings browser checks had not all completed at the latest poll; no broad acceptance claim is made.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.


## Owner-assigned Liquid Glass calendar redesign (2026-12-30)

The project owner explicitly assigned the shared calendar/date-picker visual redesign to `feature/lenya-calendar-liquid-glass`, created from the verified `development` HEAD `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`.

Scope:
- Apply a coherent Liquid Glass treatment to the shared Persian date/date-time modal and all shared form usages.
- Keep the picker centered in the viewport with a gently dimmed, blurred background.
- Preserve existing date/time behavior, Persian calendar calculations, canonical ISO values, manual entry, min/max boundaries, selection, Today and close actions, Escape/outside-click handling, focus management, RTL/LTR and reduced motion.
- Restyle the dashboard activity heatmap and personal-finance calendar surface without changing their data contracts or interaction behavior.
- Keep the work strictly presentational; no backend, route, schema, persistence or business-logic changes.

All implementation and scoped validation belong exclusively on this exact branch. Do not commit to `development` or `main`, open a PR, merge, rebase, cherry-pick or synchronize without a separate explicit owner instruction. Preserve all existing branches and PRs. Maintain `docs/calendar-liquid-glass/DEVELOPMENT_CHECKPOINT.md` and append an accurate entry to `docs/DEVELOPMENT_CHECKPOINT.md` after each logical step.


## Liquid Glass calendar redesign — integrated (2026-12-31)

Owner-authorized PR #209 was merged into `development` at `feb0d44f1b4d78b1809f411a504d48c02a3fe9ed`. The source branch `feature/lenya-calendar-liquid-glass` is preserved at `8e8e9a259f50782e2b9b5ebd479a35c4958450e8`. The focused calendar CI and dependency audit passed. The broader repository Tests workflow remained pending at integration; its previous code-equivalent attempt reported two existing, untouched financial cheque formatting assertions. No backend or financial logic was modified by this work. `main` remains `0339f608ea3055254128e7008210a1311838a14d`, untouched. All subsequent calendar development proceeds from `development`.
