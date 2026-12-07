# Tax credential boundary and identifier-index operations

## Current implementation boundary

The taxpayer, fiscal-memory and credential-reference registry stores encrypted identifiers and an encrypted reference to an external secret. It never accepts or stores private-key bytes.

The signing boundary is `App\\Contracts\\Tax\\TaxCredentialProvider`. A provider implementation must sign bytes inside its own HSM/KMS/Secret Manager boundary and may return only the signature bytes or the public certificate. It must never return, log or cache private-key material in application code.

Provider classes are registered in `config/tax.php`:

```php
'credential_providers' => [
    // 'provider-id' => App\\Services\\Tax\\Providers\\YourProvider::class,
],
```

No provider is enabled by default. This is deliberate: a draft credential reference is not proof that the referenced secret exists, is accessible, matches a certificate, or can sign. The signing service rejects missing providers, non-active credentials, revoked credentials, expired credentials and credentials outside the current tenant/workspace. It also requires an active owner/admin workspace actor before delegating the operation.

The Self-TSP algorithm and signing parameters must be supplied by a protocol adapter only after the current official technical specification is verified. The provider interface does not pick or imply an algorithm.

## Blind-index configuration

The database stores taxpayer identifiers and fiscal-memory identifiers using Laravel encrypted casts. Deterministic plaintext or unkeyed hashes must not be used for uniqueness.

Before using the registry in a deployed environment, configure:

- `TAX_IDENTIFIER_INDEX_CURRENT_VERSION`: the version selected for the current key.
- `TAX_IDENTIFIER_INDEX_KEYS`: a JSON object mapping every retained key version to an independently managed secret value of at least 32 bytes.

Example shape only; the secret value is intentionally omitted:

```dotenv
TAX_IDENTIFIER_INDEX_CURRENT_VERSION=v1
TAX_IDENTIFIER_INDEX_KEYS='{"v1":"<secret-from-host-secret-store>"}'
```

Keep these values in the host's secret store/environment configuration. Never commit actual values, place them in support tickets, or copy them into application logs. If a valid current key is unavailable, taxpayer or fiscal-memory registration fails closed.

Each digest is HMAC-SHA-256 over the tenant ID, workspace ID, identifier type and trimmed identifier. This limits equality correlation to the same Tenant, Workspace and identifier type. It deliberately does not case-fold or otherwise normalize official identifiers without an authoritative normalization rule.

## Safe key rotation

Use overlapping key versions; never replace the only key in one step.

1. Add the new key version to `TAX_IDENTIFIER_INDEX_KEYS` while retaining the old key.
2. Set `TAX_IDENTIFIER_INDEX_CURRENT_VERSION` to the new version and deploy the same key map to every application/worker node.
3. Run `php artisan tax:rebuild-identifier-indexes --batch=100`. The command decrypts existing stored identifiers in memory, adds a digest for every configured key version, and does not output identifiers or secret values.
4. Registration now fails closed if any existing record in the affected Workspace lacks the current key version. Resolve any rebuild failure before creating more taxpayer or fiscal-memory records.
5. Confirm the command completed successfully and that application nodes and queue workers have the same key map.
6. In a separate deployment, remove the old key only after the rebuild has completed for all taxpayer and fiscal-memory records and no old application node remains.

If the command fails on a duplicate digest, a decryption error or a missing key, do not remove the old key and do not bypass the uniqueness check. Investigate the affected record using an authorized, private operational process.

## Credential revocation

Credential revocation is irreversible through the current UI. Only an owner/admin can revoke a credential. The action marks it revoked, records a timestamp and actor, and emits an audit event containing only a fiscal-memory reference, prior status and an allow-listed reason code. A second revocation request is idempotent and does not create a duplicate event.

A new credential reference may be registered as a separate draft record. It is not automatically activated and does not silently replace an existing credential.

For a controlled key rotation:

1. Register the new Secret Manager reference as a separate draft credential for the same verified fiscal memory.
2. Confirm the new public-certificate fingerprint and validity metadata with the credential owner.
3. Activate the new credential only after the configured provider returns a matching, currently valid public certificate.
4. Keep the prior credential available until the new credential has passed the approved operational checks. Do not claim a signing or Self-TSP transmission test while the protocol/provider remains unconfigured.
5. Revoke the prior credential with reason `key_rotation`. The UI records this reason in the audit event.
6. Confirm the old credential can no longer be used for certificate retrieval or signing. Signing rechecks the credential after the provider call and discards a signature if revocation or key rotation occurred while the provider was working.

Never revoke the only working credential before the replacement is registered and activated.

## External blockers

No actual HSM/KMS/Secret Manager provider adapter or provider credentials are configured in this repository. No actual certificate match, private-key operation, Self-TSP signing, Sandbox transmission or Production transmission is claimed. Those operations remain disabled until a real provider adapter and the verified current official protocol are supplied.


## Internal verification and credential activation

The registry now separates three explicit transitions:

1. A taxpayer profile may move from `draft` to `active` only through an owner/admin action. This records `verified_by` and `verified_at` and emits an immutable audit event. The action is an **internal owner attestation only**; it is not an API verification or approval by the Tax Administration.
2. A fiscal memory may move from `draft` to `active` only after its parent taxpayer profile is active and an owner/admin confirms that the identifier was checked outside Lenya. The branch/workspace scope is revalidated under the workspace lock. This is also an internal attestation, not government confirmation.
3. A credential may move from `draft` to `active` only when its fiscal memory and taxpayer are active, a configured provider returns the public certificate, and the certificate fingerprint and validity window match the registered metadata. The provider call happens outside database locks; the service then reacquires the workspace-first lock order and rechecks credential, memory, taxpayer and provider-reference state before persisting activation.

The activation actor and timestamp are stored separately from the creator. Audit events contain only the fiscal-memory reference, provider ID, public certificate fingerprint and activation method. They never include the secret URI, private key, certificate PEM, signing message or signature.

The registry UI explicitly warns that taxpayer/fiscal-memory activation is an internal attestation and that credential activation does not enable invoice transmission. The provider registry remains empty by default. Without a real configured HSM/KMS/Secret Manager adapter, credential activation fails closed and the signing service remains unavailable.

The migration `2026_12_07_150000_add_tax_registry_verification_metadata.php` adds verifier/activation actor and timestamp metadata with nullable user foreign keys. These changes have been authored but remain subject to the final SQLite and MySQL 8.4 migration/test pass.


## Protocol execution kill switches

`TAX_PROTOCOL_SIGNING_ENABLED` and `TAX_PROTOCOL_SUBMISSION_ENABLED` default to `false` in both configuration and `.env.example`. The signing service refuses to call a provider while signing is disabled, even if a provider class is configured. Do not enable either flag until the current issuing-authority contract, certificate trust/revocation policy, versioned protocol adapter and authorized Sandbox test plan have been reviewed and approved. Provider certificate retrieval for activation is separate from signing and does not enable invoice transmission.


## Additional signing and payload hardening

- A credential reference must include an expected SHA-256 public-certificate fingerprint (64 hexadecimal characters). Registration cannot create a credential that has no expected certificate identity.
- Certificate retrieval accepts exactly one public X.509 certificate and rejects certificate bundles, private-key PEM blocks and oversized responses. Fingerprint and validity are checked; CA-chain, revocation-list/OCSP and protocol-specific trust checks remain blocked pending the official authority policy.
- Before signing, the provider certificate is checked. After the provider returns a signature, the public certificate is fetched and checked again. The service then locks the workspace and rechecks the credential, parent fiscal memory, taxpayer attestation, branch scope, actor permission and credential reference before returning the signature. A revocation or provider-side key rotation during the operation causes the signature to be discarded.
- Signing also requires the explicit `TAX_PROTOCOL_SIGNING_ENABLED` flag. Its default is `false`; tests enable it only for isolated fake-provider cases.
- `TaxPayloadSafetyGuard` is applied to both immutable internal documents and Outbox payloads. It recursively rejects private-key fields, Secret Manager references, password/API-key/access-token fields and private-key PEM material, including nested objects and JSON-encoded values. Encryption at rest is not treated as permission to persist private-key material.
- Credential UI displays expired status based on the registered validity end date even before a scheduled status refresh. Revocation supports explicit reasons, including `key_rotation`.
