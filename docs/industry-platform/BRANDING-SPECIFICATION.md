# Lenya Business Identity & Workspace Branding

## Product rule

Each business Workspace may carry its own brand identity, while Lenya's product identity and security boundaries remain visible and unchanged. Workspace branding never grants access or changes a member's role.

## Brand data

A Workspace brand profile should support:
- trading/display name and legal name;
- primary logo and optional light/dark variants;
- compact mark / symbol;
- slogan and business description;
- business email, telephone, website and address, linked to canonical Organization data where practical;
- optional controlled brand colours only if they map to existing design tokens and approved theme constraints;
- version, status and timestamps.

Do not duplicate organization legal/contact data into an ungoverned parallel source. Establish a single source of truth.

## Ownership and isolation

- Every brand record must include tenant and Workspace ownership.
- Enforce a composite uniqueness constraint for the brand profile per Workspace (unless a deliberate revision model is used).
- Resolve brand data only after validating current tenant, active membership and Workspace authorization.
- Never resolve another Workspace's logo by a client-supplied path or untrusted ID.
- Employees inherit the current Workspace's brand presentation, not any additional permission.
- Audit who changed business name, logos, contacts and theme settings.

## Media pipeline

- Upload through an authenticated, permission-checked endpoint.
- Validate file size and decoded dimensions.
- Inspect actual MIME/content rather than trusting filename or request Content-Type.
- Allow only approved raster formats in the initial scope; reject SVG unless a separately reviewed sanitization pipeline is implemented.
- Re-encode images server-side, strip unnecessary metadata, generate bounded thumbnails and reject malformed images.
- Use private Workspace-scoped storage with server-generated names and non-guessable references.
- Never store uploads in an executable/public web root.
- Track asset versions and maintain a safe fallback to the last approved logo.
- Deletion must respect active references and retention policy; do not make an irreversible cleanup part of initial rollout.

## Rendering

- Workspace header, business dashboard, profile/settings, business forms and relevant workspace reports may show the Workspace logo/name.
- The global Lenya application mark and product name must remain visible.
- Keep a clear “Powered by Lenya” attribution in appropriate workspace surfaces.
- If an image is unavailable or invalid, use the built-in Lenya-approved fallback.
- Respect existing light/dark mode, RTL and responsive components. Do not redesign the global dashboard or replace the design system.

## Acceptance and privacy

- Cross-Workspace logo URL or ID substitution must return no data.
- Employees see only the brand of the currently authorized Workspace.
- Updating the logo does not modify membership, roles, entitlements or permissions.
- Public pages must not expose private uploads unless a specific asset is deliberately published through a separate reviewed flow.
