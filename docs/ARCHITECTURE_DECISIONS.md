# Architecture decisions

These decisions record the project contract and Phase 00 recommendations. Proposed decisions require confirmation in the phase where they affect the implementation.

| Decision | Status | Rationale and implications |
| --- | --- | --- |
| Conventional Laravel modular monolith | Accepted project constraint | One deployable backend suits the delivery window. Use Form Requests for input, Resources for output, Policies for authorization and Actions for transactional workflows shared by HTTP and Filament. |
| Sanctum stateful SPA sessions | Accepted project constraint | Use cookies and CSRF protection with Angular. Start with a same-origin topology where available. Verify HTTPS, session persistence, reset/verification links and the real browser flow before deployment. |
| Dual user identifiers | Accepted compatibility constraint | Bigint remains the account/session/Spatie identity and UUID remains a unique domain identifier. Maintain typed FKs and public UUID compatibility. Add new independent bigint IDs where appropriate. |
| Organization-scoped authorization | Proposed mechanism | Use Spatie for platform roles and a single explicit membership-scoped role mapping for tenant actions, subject to foundation review. Policies resolve the organization, active membership and assignment when applicable. Never promote legacy company or developer tags directly to privileges. |
| Dedicated publication aggregate | Accepted business rule | A physical property is persistent. A publication has purpose, its own state and approval/expiry timestamps. Use transactions, row locks and histories for approval, expiry and renewal. The public eligibility query excludes expired rows immediately. Apply that guarantee to legacy and new read paths and caches. |
| Versioned public API and additive cutover | Proposed rollout | Maintain v1 UUID compatibility and inventory current behavior in OpenAPI. Introduce explicit listing resources and reconcile data before read cutover. Visibility and privacy take precedence when a legacy response includes sensitive fields. |
| Database-engine verification | Accepted audit gate | SQLite is useful for fast regression tests. PostgreSQL rehearsal must cover generated columns, numeric precision, referential integrity, schema locks, unique constraints and concurrent transitions. |
| Private documents | Accepted security constraint | Store documents privately outside public media. Authorize documents by subject and tenant on download, and keep sensitive values out of logs and audit payloads. Validate storage signing and file handling before deployment. |
| Git provenance before baseline commit | Phase 00 recommendation | Recover a checkout with authoritative history and compare it to this copy. A fresh history would provide no way to reconcile existing changes or establish the prior tracked state. Keep all changes local until reviewed. |
