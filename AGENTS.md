# Repository Agent Instructions

## Branch governance (mandatory)

Before making any change, read `docs/coordination/branch-governance.md`.

The following exact branches are currently authorized for active assistant development:

- Assistant 1 — payroll, insurance, tax, cheques and liquidity: `assistant-1-compliance-operations`
- Assistant 2 — manufacturing, costing, WIP and project accounting: `assistant-2-manufacturing-costing`
- Assistant 3 — subscriptions, billing, loyalty, messaging, APIs and integrations: `assistant-3-billing-customer-ux`
- Assistant 3 — Lenya Growth platform acquisition, CRM, campaigns, analytics, experiments and content: `feature/lenya-growth-platform` (owner-assigned 2026-12-11; exact branch and scope only)
- Owner-assigned Docs loading experience: `feature/docs-nonblocking-loading` (2026-12-30; public Docs navigation waiting feedback, request-scoped Markdown catalog caching, lighter article payloads and scoped tests only).
- Owner-assigned Liquid Glass calendar redesign: `feature/lenya-calendar-liquid-glass` (2026-12-30; shared calendar/date-picker visual system only).
- Owner-directed Growth leads UI refinement: `feature/growth-leads-layout` (owner-assigned 2026-12-30; exact presentation-only scope).
- Assistant 4 — shared operations, Store, Restaurant, Gaming, Hospitality and UX: `assistant-4-operations-vertical-ux-2026-12-10`
- Jack — Lenya Home and business-specific dashboards (Gaming, Hospitality, Restaurant/Cafe, Store), owner/operator experience, and scoped Gaming customer-payment permission: `feature/lenya-business-dashboards-jack` (owner-assigned 2026-12-12; exact branch and scope only)
- FAKI — Lenya AI assistant identity and the `/ai` visual/interaction experience, three conversation modes, reference regression and recovery documentation: `feature/lenya-ai-experience-faki` (owner-assigned 2026-12-13; exact branch and scope only)
- Fakap — workspace families, shared pricing/subscriptions, entitlements, billing lifecycle and unified workspace dashboard: `feature/lenya-pricing-dashboard-fakap-2026-12-13` (owner-assigned 2026-12-13; exact branch and scope only)
- Assistant 3 — Identity, Workspace RBAC and governance: integration explicitly authorized on 2026-12-24 through PR #177 into `development` from `feature/lenya-identity-access-governance-v5`; preserve the source branch for audit/recovery and make any follow-up implementation on `development` only unless the owner explicitly reassigns it.

The previous Assistant 4 branch `assistant-4-operations-vertical-ux` is frozen and preserved for audit/recovery. The project owner reassigned the Assistant 4 workstream to `assistant-4-operations-vertical-ux-2026-12-10` on 2026-12-10. This branch was initially based on `2daf8984618cfe0dd5852ea2ddb904f6e5f85f37`; two ordinary merge commits brought in development through `8a470512270bf07a3f3308b44fc75bd38865e4c0`, and PR #105 integrated the work into `development` at merge commit `64c64926935b51bbe4928724ed3ee0f4deb4f3af` on 2026-12-10. Continue Assistant 4 work only on this authorized branch; the former branch remains frozen and preserved.

The project owner explicitly authorizes Assistant 3's separate Lenya Growth workstream on `feature/lenya-growth-platform` from 2026-12-11. This is a narrow exception to the frozen `feature/*` rule for that exact branch only; it does not authorize edits to `development`, `main`, or another workstream. Keep the Growth module platform-scoped, use the configured platform-admin allowlist, preserve tenant/workspace isolation and pseudonymous public analytics, and keep Marketing Agent outputs non-executing until separately approved.

Do not create new commits, switch work onto, or continue development on any other existing branch unless the project owner explicitly reassigns that branch in writing. Other branch refs are frozen historical, integration, verification, or review snapshots. A frozen branch is not automatically considered complete or safe to delete.

Rules:

1. Work only on the one assigned active branch. Do not switch to another assistant's branch.
2. Do not push commits to `main`. Do not merge any workstream PR without explicit project-owner approval.
3. All accepted work is integrated into `development` through a reviewed PR. Keep the source branch for audit/recovery.
4. Never delete, force-push, rename, or rewrite any existing branch unless the project owner explicitly authorizes that exact operation.
5. If the assigned branch is missing, diverged unexpectedly, or has an unclear checkpoint, stop and ask the coordinator; do not guess another branch.
6. Update the workstream progress/recovery checkpoint after each logical implementation step so a restarted assistant can resume safely.
7. Do not infer completion from a branch name, closed PR, or historical test result. Confirm the current branch head, comparison with `development`, exact-SHA validation, and owner acceptance.

## Coordinator-only temporary integration exception (2026-12-08)

The project owner requested a repository-wide non-AI branch reconciliation into `development`. The coordinator may use `coordinator/moadian-development-reconciliation-2026-12-08` solely as a one-time integration candidate for Self-TSP PR #71, based on the then-current `development` head. This is not an additional active assistant development branch and does not authorize feature development by any assistant on that branch. Keep `assistant-1-moadian-self-tsp` as a frozen source/audit branch. The candidate must remain isolated until the exact candidate-head CI is green and it is merged only into `development`; `main` stays untouched. After the integration decision, freeze the coordinator candidate as history.

## Coordinator-owned Lenya AI integration exception

The project owner authorized completion and integration of the four-assistant Lenya AI system into `development`. The one-time staging branch `coordinator/ai-development-integration-2026-12-10`, created from `e8a458e96ed9d49595469aaa0a87c5961a044729`, was merged through PR #103 at `87d7ae09174a1340859eb62db6145fef002b9f37` on 2026-12-10. It carried the reviewed AI Core, Actions/Forms, Memory/Knowledge, Voice/UI, migrations, tests, routes, and documentation from the frozen source candidate `coordinator/ai-integration-final-2026-12-10`.

The staging branch is now historical and must not be used for additional work. Preserve the source candidate and all `ai-*`, `verify/*`, and `security/*` historical refs. Never delete, force-push, rename, or rewrite them. Keep `main` unchanged until the project owner completes local acceptance and separately authorizes a release.

Do not directly push to `development`; use the reviewed staging PR and require exact-head CI and security checks to pass before integration. Update this instruction and `docs/coordination/branch-governance.md` before any further coordinator branch is created.


## Coordinator-owned free AI API failover workstream (2026-12-10)

The project owner explicitly authorized the coordinator to create and use `coordinator/ai-api-integration` from development HEAD `114676cdbe79107f31391b4c2a82cf210fccff53` for the free-tier, multi-provider AI API failover implementation. This is a one-time AI coordinator workstream, not a general-purpose assistant branch.

Scope: add a provider-neutral OpenAI-compatible runtime with ordered fallback across explicitly configured zero-priced/free-tier model endpoints; retain the Ollama local runtime unchanged for private deployments; preserve AI chat streaming, tool-call preview/approval lifecycle, workspace isolation, memory, knowledge, and voice integrations. Provider availability and free quotas are volatile, so provider adapters must be configurable and must fail closed rather than silently use paid models or paid endpoints. Provider credentials remain deployment secrets and must never be committed.

All accepted changes go to `development` through a reviewed PR after exact-head CI and security checks pass. Never push to or merge into `main`. Preserve all other branch refs. Freeze this coordinator source branch after the integration decision.


## Owner-directed Ollama AI continuation on development (2026-12-10)

The project owner explicitly instructed the coordinator to continue the original Lenya AI product roadmap directly on the development branch, using Ollama as the local inference runtime. This is a narrow, owner-authorized exception to the frozen-branch and staging-only rules above.

- New Ollama AI implementation commits may be recorded directly on development.
- Keep all changes within the approved Lenya AI roadmap and its existing ownership boundaries.
- Preserve all historical, frozen, and assistant workstream branches; do not delete, rename, rewrite, or force-push them.
- Do not change or merge into main. The owner will perform local acceptance before any release decision.
- Keep external AI APIs out of the production inference path; local Ollama remains the default runtime.
- Record meaningful progress in docs/ai-execution/OLLAMA-COMPLETION-CHECKPOINT.md.


## Owner-assigned Jack business dashboards workstream (2026-12-12)

The project owner explicitly assigned Jack to `feature/lenya-business-dashboards-jack` for the unified Lenya Home and business-specific dashboards mission. This is a narrow exception to the frozen `feature/*` rule for that exact branch and scope only. Keep all work on that branch, preserve existing branch and PR histories, do not commit directly to `development` or `main`, and do not merge without explicit owner approval. Maintain `docs/coordination/jack-business-dashboards/STATUS.md` and `CHECKPOINT.md` as durable recovery records.


## Owner-assigned Juliet Lenya AI Experience workstream

The project owner explicitly assigned Juliet to the full visual and interaction redesign of the existing Lenya AI page on `feature/lenya-ai-experience-juliet`. This is a narrow owner-authorized exception to the general frozen `feature/*` rule and applies only to this exact branch and the Lenya AI Experience scope.

Scope: faithfully rebuild the user-approved AI dashboard reference at `/ai`; preserve the existing AI chat, local voice, history, authentication, workspace isolation and API contracts; implement Text Chat, Voice Message and turn-based Live Voice presentation; use an optimized image base with SVG/CSS motion; add screenshot-based visual regression and durable recovery records. No broad AI runtime rewrite, paid provider, unrelated dashboard change, or change to `main` is authorized by this assignment.

Keep all new work on `feature/lenya-ai-experience-juliet`. Do not push directly to `development` or `main`, do not merge any branch or PR without explicit owner approval, and preserve every existing branch and PR. Maintain `docs/ai-execution/juliet/STATUS.md`, `TASKS.md`, and the other Juliet mission records after each logical step. The initial branch base is the verified `development` HEAD `1a055fb3b576d4f8981b8d3f47810f20e152dc8a`.


## Owner-assigned FAKI Lenya AI Experience workstream

The project owner assigned FAKI on 2026-12-13 to continue the approved Lenya AI experience on the exact branch `feature/lenya-ai-experience-faki`, created from the verified `development` HEAD `15092388a9464a4b58dc6d9e97e67c75087ace08`. This is a narrow owner-authorized exception to the general freeze of `feature/*` branches and applies only to the FAKI assistant-identity and Lenya AI experience scope.

Scope: preserve and refine the integrated `/ai` dashboard from the user-approved 1680×936 reference; keep the Lenya product brand distinct from the assistant identity FAKI; retain the exact original reference asset and all existing Text Chat, Voice Message and Live Voice behavior; preserve authenticated history, private audio access, workspace authorization, current AI APIs and local-first backend contracts; maintain the FAKI recovery files under `docs/ai-execution/faki/`; and add independent FAKI frontend/browser/visual validation.

The existing Juliet implementation and its history are historical source material already integrated into `development`; do not resume development on or rewrite the Juliet branch. Preserve `docs/ai-execution/juliet/lenya-ai-reference.webp` and every historical branch/PR.

Keep all FAKI work on `feature/lenya-ai-experience-faki`. Do not push directly to `development` or `main`; use a reviewed PR into `development` after exact-head quality, browser, MySQL and security checks pass. The mission authorizes integration into `development` after acceptance criteria are satisfied. Keep `main` untouched until the owner completes local acceptance and separately authorizes a release. Never force-push, rewrite history, delete branches, commit secrets, or change unrelated workstreams.


## Owner-assigned Fakap workspace pricing and dashboard workstream (2026-12-13)

The project owner explicitly assigned Fakap to `feature/lenya-pricing-dashboard-fakap-2026-12-13` for the unified workspace-family, shared subscription/pricing, entitlement, billing-lifecycle and workspace-dashboard mission. This is a narrow exception to the general frozen `feature/*` rule and applies only to this exact branch and scope.

Scope: preserve one permanent free personal workspace per user; distinguish personal/business workspace type from the commercial/industrial/contracting activity profile; extend the existing Tenant-owned Subscription/Plan/PlanEntitlement architecture without creating parallel billing or ledger systems; enforce one shared `business_workspaces` quota across commercial, industrial and contracting workspaces; preserve archived workspaces in quota calculations; keep invited memberships outside the invitee's payer quota; apply safe downgrade/read-only behavior; and implement the unified RTL workspace and subscription experience. Existing commercial OrganizationBusinessType values must remain intact. The `/ai` page and all existing vertical/financial capabilities are outside scope and must remain unchanged.

All new work must stay on `feature/lenya-pricing-dashboard-fakap-2026-12-13`, based on development HEAD `15092388a9464a4b58dc6d9e97e67c75087ace08`. Do not push directly to `development` or `main`, do not merge any PR without explicit owner approval, and preserve all existing branches and PRs. Maintain `docs/coordination/fakap-workspace-pricing-dashboard/` with STATUS, CHECKPOINT, ROADMAP, DECISIONS, TASKS, CHANGELOG, TEST-REPORT and DESIGN-RESEARCH. This exception does not authorize changes to Jack's business dashboard ownership scope, Juliet's AI experience, other assistants' workstreams, credentials or production payment configuration.


## Owner-directed Apple HIG redesign continuation on development (2026-12-14)

The project owner explicitly directs the product-wide Lenya Apple HIG redesign to continue directly on the `development` branch, as documented in `docs/DEVELOPMENT_CHECKPOINT.md`. This is a narrow superseding instruction for this mission only; it does not reassign any other assistant workstream or authorize use of another branch. All further Apple HIG implementation and recovery updates belong on `development`. Keep `main` untouched, do not merge any branch or pull request, and preserve the historical source branch `feature/lenya-apple-hig-design-system-2026-12-13`. Update the root checkpoint and design-system status after each logical slice.


## Owner-assigned Flame AI Assistant workstream (2026-12-16)

The project owner explicitly assigned the Flame AI visual assistant workstream to `feature/flame-ai-assistant`, based on the latest `development` branch. This is a narrow exception to the general frozen-`feature/*` rule and applies only to the new Flame visual identity, global floating launcher, and its presentation on `/ai`.

Scope:
- Use the owner-provided `glyph_flame_energy_orbit_gentle_wakeup.html` as the visual source of truth; preserve the transparent glyph flame, gentle sleeping/waking eyes, travelling energy orbit, delayed halo, and voice-wave microphone.
- Integrate the flame with the existing authenticated Lenya AI interfaces and existing chat, history, tools, memory, voice and workspace authorization; do not create a parallel AI runtime.
- Keep microphone activation explicitly user-initiated and preserve existing local-first voice and audio privacy behavior.
- Keep the work visually scoped to the AI launcher and AI experience. Do not modify unrelated application icons or other assistant workstreams.
- Maintain `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md` and the root `docs/DEVELOPMENT_CHECKPOINT.md` on this workstream branch.

Keep all new work on `feature/flame-ai-assistant`. Do not push commits directly to `development` or `main` for feature implementation. Do not open or merge a PR unless the owner explicitly requests the next integration step. Preserve all existing branch histories, including `feature/lenya-ai-experience-faki`. Never force-push, rewrite history, delete branches, commit secrets, or change unrelated workstreams.


## Owner-assigned Reservation, Check-in and Guest Lifecycle workstream (2026-12-16)

The project owner explicitly assigned the guest lifecycle mission to `feature/reservation-checkin-checkout-lifecycle`, created from the verified `development` HEAD `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`. This is a narrow owner-authorized exception to the general frozen-`feature/*` rule and applies only to the hospitality reservation, check-in, stay extension, folio settlement and check-out lifecycle.

Scope:
- Use the existing Hospitality domain services, reservation/stay/folio tables, accounting ledger, permissions and UI contracts; do not create a parallel booking or payment ledger.
- Enforce date/time eligibility, one-time check-in, room availability, auditable stay ownership, and safe stay-extension history.
- Keep scheduled due-for-checkout processing independent of an open browser; never treat time expiry as actual guest departure.
- Require the real folio balance to be settled before actual checkout unless a separately authorized and audited exception is implemented.
- Preserve all historical guest, reservation, folio, payment, refund and ledger records.
- Maintain `docs/reservation-checkin-checkout-lifecycle/DEVELOPMENT_CHECKPOINT.md` and the root `docs/DEVELOPMENT_CHECKPOINT.md` after every logical implementation slice.

Keep all new work on `feature/reservation-checkin-checkout-lifecycle`. Do not commit or push mission changes to `development` or `main`. Do not create or merge a PR unless the owner explicitly requests the integration step. Preserve all branch histories; never force-push, rewrite history, delete branches, commit secrets or change unrelated workstreams.


## Owner-assigned Choslo reservation booking wizard workstream (2026-12-17)

The project owner explicitly assigned Choslo the hospitality reservation booking-wizard redesign on the exact branch `feature/reservation-booking-wizard`, created from the verified `development` HEAD `cad7bb05e3c98a4560d5e224953330982dc0d569`. This is a narrow exception to the general frozen-`feature/*` rule and applies only to the booking-creation experience for the existing Hospitality reservation domain.

Scope:
- Replace the default single-form booking journey with a mobile-first five-stage wizard: Persian date-range selection, stay details/guest count/available room and valid rate, reserver details, review/price summary, and final confirmation.
- Reuse the existing Persian calendar helpers, HospitalityController, HospitalityService, availability endpoint, reservation storage contract, branch/workspace scoping, price snapshots, financial permission checks, transaction locks, overlap checks and idempotency. Do not introduce parallel reservation, availability, rate, guest, payment or ledger models.
- Respect the existing schema: a reservation currently stores one room and one total guest_count; do not pretend adult/child breakdown or multi-room booking is supported unless a separate, reviewed domain change is justified.
- Preserve the existing one-page form only as a hidden fallback while the wizard becomes the primary booking entry point. Do not persist sensitive reserver data in localStorage, URL parameters or client logs.
- Maintain a dedicated recovery checkpoint under `docs/reservation-booking-wizard/DEVELOPMENT_CHECKPOINT.md` and append accurate progress to the root `docs/DEVELOPMENT_CHECKPOINT.md` after each logical slice.

The owner explicitly authorized integration of `feature/reservation-booking-wizard` into `development` on 2026-12-17. This workstream is now maintained on `development`; use only `development` for all follow-up implementation and fixes. Preserve the source branch as an audit/recovery reference. Never modify `main`, force-push, rewrite history, delete branches, commit secrets or change unrelated workstreams.


## Monica user activity calendar — integrated (2026-12-19)

The owner-authorized user activity calendar workstream from `feature/github-style-user-activity` has been reconciled into `development` through PR #169. All follow-up fixes and enhancements now belong on `development`; preserve the source feature branch as audit/recovery history. The integration preserves the latest development dashboard reveal behavior and its CoreWorkspace contract while adding the UserActivity calendar. Keep `main` untouched; no history rewrite or branch deletion.


## Owner-assigned Jozi Flame Living Avatar Visi workstream (2026-12-19)

The owner-supplied Jozi mission explicitly authorizes the exact branch `feature/flame-living-avatar-visi`, created from development commit `5025b7206f11cd52b054680de421aea2e1bd0200`. This is a narrow exception to the general freeze of other `feature/*` branches, and applies only to replacing the existing Flame appearance with the Visi-powered Flame Living Avatar in the existing launcher and `/ai` experience.

- Keep all implementation, tests, documentation and checkpoint commits only on `feature/flame-living-avatar-visi`.
- Preserve the existing Lenya AI runtime, permissions, workspace scope, voice capture/playback and tool lifecycle; Visi remains a visual adapter and may not bypass server-authorized tool execution.
- Keep the existing Flame renderer only as a failure fallback; do not show it alongside Visi during the normal experience.
- Do not commit directly to `development` or `main`. Do not create a Pull Request, merge, rebase or synchronize this branch unless the owner explicitly requests that exact next action.
- Preserve every other assistant branch and all existing PR history. Never force-push, delete or rewrite branch history.
- Maintain `docs/checkpoints/FLAME_LIVING_AVATAR.md` and append accurate progress to `docs/DEVELOPMENT_CHECKPOINT.md` on this branch.


## Owner-assigned Assistant 4 — Financial, Commercial, Integrations and Platform workstream (2026-12-21)

The project owner explicitly assigned Assistant 4 the financial, commercial operations, external integrations and platform-management mission on the exact branch `feature/lenya-financial-commercial-platform`, created from the verified `development` HEAD `abdd55484c8502d63508554e6a93f324cce50d04`.

Scope is limited to:
- Complete existing financial reconciliation, reporting, receivables/payables, cheque maturity, branch document flows, reversal history and multi-currency policy.
- Harden commercial pricing, order approvals, discount controls, cash/stock concurrency and accounting links using existing shared domains.
- Complete reusable import/export adapters, webhook recovery/idempotency, email/SMS operational status and safe external-integration contracts.
- Complete platform capacity/usage, workspace/plan lifecycle, audit, retention and organization-account administration.

Rules:
- Keep all implementation, commits and recovery documents only on `feature/lenya-financial-commercial-platform`; do not commit or push to `development` or `main`.
- Keep `main` untouched. Do not merge, rebase, cherry-pick, close, or auto-merge any branch or PR without explicit owner authorization.
- Preserve all other branches and workstream scopes. Reuse existing Financial, Payments, Operations, DataExchange, Integrations, Subscriptions, Tenancy and PlatformAdmin services; do not create parallel ledgers, subscription systems or tenant boundaries.
- Do not claim live external connectivity without configured credentials and verified provider contracts. Production payment, SMS, email and external side effects remain disabled unless separately approved.
- Maintain `docs/FINANCIAL-COMMERCIAL-PLATFORM-CHECKPOINT.md` after each logical implementation slice. Complete implementation before the broad final test matrix; perform only essential safety checks during development.


## Owner-assigned Growth leads layout workstream (2026-12-30)

The project owner explicitly assigned the isolated visual and layout refinement of `/admin/growth/leads` to `feature/growth-leads-layout`, created from the verified `development` HEAD `98bc62282851a657c734dea89bfe87ba4d12a34a`.

Scope is presentation-only: improve whitespace, hierarchy, responsive Kanban lane/card widths, form spacing, and list-view readability. Preserve lead data, CRM workflows, permissions, routes, server contracts, pagination, drag-and-drop, assignment, follow-up, bulk actions, payment/refund ledger behavior, and all existing labels/content semantics.

Keep all implementation, tests, and recovery records on `feature/growth-leads-layout`. Do not commit to `development` or `main`; do not merge, rebase, cherry-pick, synchronize, or open a PR unless the owner explicitly requests that step. Keep `main` untouched and preserve every existing branch.

## Owner-assigned Growth Agent non-blocking waiting experience (2026-12-30)

The project owner explicitly assigned the isolated waiting-state and interaction refinement for `/admin/growth/agent` to `feature/growth-agent-nonblocking-wait`, created from development HEAD `d2a00901e27ed4d6d4bdcab408e4060d1c46102e`.

Scope is limited to the Growth Agent page experience: provide a clear, accessible, animated but non-modal activity indicator while analysis is processing; show elapsed time without inventing a completion percentage; keep the prompt editable and the rest of the page interactive; prevent duplicate submissions while one request is active; respect reduced motion and RTL. Preserve the existing POST route, controller, aggregated-data privacy boundary, AI runtime, response contract and audit behavior. Do not add polling, background jobs, external providers, persistent prompt storage or new agent capabilities.

Keep all implementation, focused tests and recovery records on `feature/growth-agent-nonblocking-wait`. Do not commit to `development` or `main`; do not merge, rebase, cherry-pick, synchronize or open a PR unless the owner explicitly requests that exact next action. Keep `main` untouched and preserve all existing branches. Maintain `docs/growth/AGENT_NONBLOCKING_WAIT_CHECKPOINT.md` and append a concise, accurate entry to `docs/DEVELOPMENT_CHECKPOINT.md` on this branch.


## Owner-assigned Docs non-blocking loading experience (2026-12-30)

Keep all implementation, tests, and recovery records for the public `/docs` navigation loading experience on `feature/docs-nonblocking-loading`. Scope is limited to accessible, non-blocking Inertia navigation feedback, restrained route-entry motion, request-scoped Docs catalog/Markdown reuse, reduced article response payloads, and focused Docs tests. Preserve public article access, search, related/previous/next navigation, feedback POST behavior, safe Markdown rendering, RTL, keyboard access and reduced-motion support. Do not alter unrelated pages, route semantics, content publication/access rules or persistence. Do not commit to `development` or `main`; do not merge, rebase, cherry-pick, synchronize or open a PR unless the owner explicitly requests that exact next step. Preserve every existing branch and keep `main` untouched. Maintain `docs/docs-loading-experience/DEVELOPMENT_CHECKPOINT.md` and append accurate progress to `docs/DEVELOPMENT_CHECKPOINT.md` on this branch.


## Owner-authorized dashboard layout integration (2026-12-30)

The owner authorized integration of `feature/dashboard-layout-experience` into `development` through PR #188. The feature adds four-dot card reorder, a separate side width handle, touch support, animated interaction feedback and container-responsive dashboard widgets. Preserve the existing per-account layout preferences, profiles, visibility, undo/redo, keyboard alternatives and backend preference contract. Keep `main` untouched. The branch was synchronized with the latest development history as part of the authorized integration; no unrelated Docs loading experience changes may be removed.


## Owner-directed announcements inbox filter/card stability — integrated (2026-12-30)

- PR #191 merged `feature/announcements-filter-card-stability` into `development`.
- Merge commit: `cf3951db9e5191c0a7125f04fc69f492ff5fd886`; merged source head: `ccf93f45737af6b5ca8ce6303e400ca50534de3b`.
- The source branch is preserved as a historical audit/recovery ref and is no longer an active workstream.
- Follow-up changes belong on `development` unless the project owner explicitly assigns another branch.
- `main` remains untouched.


## Shared Persian date-picker modal — integrated (2026-12-30)

The owner-authorized `feature/global-date-picker-modal` change was integrated through PR #195 (merge commit `441056f82d6b9b69e902de0149cc7fff2cfdf39f`) into `development`. All follow-up implementation belongs on `development`; preserve the original feature branch `feature/global-date-picker-modal` at `e459f5d334270b3df94560ddb2ef99978480ae67` for audit/recovery. Shared Persian date and datetime fields now default to the viewport-level calendar modal, while ISO form values, range validation, non-Persian native controls, keyboard/focus behavior and reduced-motion support remain intact. Keep `main` untouched; do not rewrite or delete source branch history.


## Owner-directed compact page-context navigation — integrated (2026-12-30)

The owner-authorized workstream on `feature/compact-page-context-navigation` has been integrated into `development` through PR #196. The work consolidates authenticated page-level titles, concise descriptions, back links and primary actions in the shared app navigation across 107 page files. Preserve the source branch at its final merge head for audit/recovery; all follow-up implementation belongs on `development`. Keep `main` unchanged.


## Owner-assigned Liquid Glass calendar redesign (2026-12-30)

Keep all implementation, focused tests, and recovery records for the unified Lenya calendar visual redesign on `feature/lenya-calendar-liquid-glass`. Scope is limited to:
- Re-style the shared Persian date/date-time calendar overlay and all forms that use it with a restrained Liquid Glass treatment.
- Preserve the centered viewport-level modal, softly blurred/dimmed backdrop, close/selection transitions, Persian calendar arithmetic, ISO 8601 form values, min/max validation, manual input, Today action, keyboard behavior, focus restoration, reduced-motion behavior, locale handling, and current disabled/read-only behavior.
- Bring the dashboard activity calendar and personal-finance calendar surface into the same visual language without changing their data, range selection, navigation, event selection, keyboard access, or page layout semantics.
- Keep mobile sizing, RTL/LTR, light/dark themes, contrast and readable date states.

Do not change backend behavior, routes, persistence, financial/activity calculations, or unrelated form controls. Do not modify `development` or `main`; do not merge, rebase, cherry-pick, synchronize, or open a PR unless the owner explicitly requests that exact next step. Preserve every existing branch and PR. Maintain `docs/calendar-liquid-glass/DEVELOPMENT_CHECKPOINT.md` and append a concise, accurate entry to `docs/DEVELOPMENT_CHECKPOINT.md` on this branch.
