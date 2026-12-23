# External Integration Contracts

## Reservation channels (OTA / hotel booking providers)

The application has a provider-neutral adapter boundary under App\\Contracts\\Integrations\\ReservationChannelAdapter. It covers reservation import, availability publishing, rate publishing and cancellation. It is separate from HospitalityService: provider payloads must be authenticated and normalized first, and local reservation rules, availability checks, audit events and financial posting remain owned by existing Hospitality application services.

### Adapter requirements

- Implement key(), capabilities(), checkConnection() and execute().
- A provider may report connected only after a real authenticated, read-only connectivity probe succeeds. Missing credentials must report not_configured or unknown, never connected.
- Every operation carries positive tenant, workspace and branch IDs. The provider adapter must resolve credentials for that exact workspace and must not fall back to another tenant's credentials.
- Every write operation carries a caller-generated idempotency key. The adapter must map it to the provider idempotency mechanism where available, and locally deduplicate before retrying when the provider has no such mechanism.
- Results contain only a status, external reference/cursor and safe error code. Do not persist provider response bodies, access tokens, guest payment details or raw exception messages in platform-wide logs.
- Retry only transient outcomes. Permanent validation or authentication failures must not enter an unbounded retry loop.
- The adapter must not write directly to Hospitality tables. It returns a normalized result for an authorized application service to validate and commit in a tenant-scoped transaction.

### Normalized operations

| Operation | Direction | Required local scope |
|---|---|---|
| reservations.pull | Provider to Lenya | Tenant, Workspace, Branch |
| availability.push | Lenya to Provider | Tenant, Workspace, Branch |
| rates.push | Lenya to Provider | Tenant, Workspace, Branch |
| reservation.cancel | Lenya to Provider | Tenant, Workspace, Branch |

### Registry and connection visibility

Provider adapters are registered in config/reservation_channels.php. The default provider list is empty. ReservationChannelRegistry resolves only explicitly configured classes, validates each adapter key and advertised capabilities, and converts thrown health probes to unknown rather than claiming a healthy connection. Its overview omits credentials and raw provider responses.

No OTA provider is configured or connected by this change. A real provider still requires an approved provider, workspace-scoped credential storage, webhook signature rules, field mapping, rate/availability synchronization, reconciliation and a provider-backed sandbox test.

### External commerce channels

Marketplace and social-commerce order/catalog integrations are intentionally not represented as hotel reservation adapters. They need a separate commerce contract covering product identifiers, catalog updates, inventory reservations, orders, cancellations, fees and settlement reconciliation. No external commerce channel is reported as connected until that contract and provider implementation are added.