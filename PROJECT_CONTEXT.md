# AqarSyriaNL project context

AqarSyriaNL is a Syrian real estate marketplace with a responsive Arabic RTL web interface. Delivery is scoped to two months and a $2500 budget for one developer experienced in Angular and basic Laravel CRUD. Prioritize P0 in a conventional Laravel modular monolith. Future features require explicit approval.

The [Phase 16 read contract](docs/personal-owner-workspace.md) documents the personal owner workspace API and its authorization boundaries.

Phase 16.2 extends the existing Filament administration panel with [record details and dashboard workflows](docs/admin-panel-architecture.md) and [dedicated session timeouts](docs/admin-session-security.md). The [phase report](docs/phase-16-2-filament.md) tracks acceptance evidence.

The [Phase 17 checkpoint](docs/phase-17-backend.md) covers the [public location contract](docs/public-location-contract.md) and tracks the remaining consent and organization work.

The disposable development preview workflow is documented in [client preview environment](docs/client-preview-environment.md). It is not production deployment.

Phase 17.2 adds [independent company registration](docs/account-onboarding-contract.md) and [public location recovery](docs/public-location-contract.md). The [recovery report](docs/phase-17-2-backend.md) records rollout and acceptance evidence.

## Technology and repository baseline

- The existing REST backend uses Laravel 13 and PHP 8.5. The inspected installation has Laravel 13.43.0, PHP 8.5.13, Sanctum 4.5.0, and Spatie Laravel Permission 8.5.1.
- PostgreSQL is the target database. The example environment defaults to SQLite, and the PHPUnit configuration specifies SQLite in memory. Verify PostgreSQL-specific migrations, constraints, and concurrency against an isolated PostgreSQL database when the relevant phase is implemented.
- The target frontend uses Angular, PrimeNG, Tailwind CSS, and Leaflet. This backend declares Tailwind CSS 4 and Vite. The existing administration panel uses Filament 5.12.7 and Livewire 4.4.13. Use Git and GitHub for version control and review. Never push to main automatically.
- First-party SPA authentication uses Sanctum stateful cookies and Laravel sessions with CSRF protection. Use Laravel Policies and Spatie permissions for server-side authorization.
- Current API routes include registration, login, logout, password reset and reset requests, signed email verification, and the current-user endpoint under `/api/v1`. The current public property routes are `GET /api/v1/properties` and `GET /api/v1/properties/{id}`, with UUIDs for property detail. See `AGENTS.md` for the target listings and auth contract. Keep OpenAPI aligned with implemented routes and behavior.

## Actors and business rules

| Actor | Access |
| --- | --- |
| Guest | Anonymous with no stored role. Limited public listings and basic search. |
| Property seeker | Registers and completes preference onboarding. Purpose, property type, and location are required. Eligible seekers can save favorites and request contact. |
| Property owner | Manages only authorized properties and listings. |
| Company admin | Manages their own organization, employees, and listing assignments through an active membership. |
| Company employee | Joins by invitation and works within an active membership, assigned permissions, and listing scope. |
| Website admin | Securely provisioned outside public registration. Handles platform moderation, verification, and administration. |
| Real estate developer | Advertises through an authorized developer organization. Projects, buildings, and units are future scope. |

Users may hold multiple authorized roles. Resolve organization access from active membership and scoped permissions on the server. Keep platform administration separate from organization roles. Limit private contact details, exact private locations, and verification documents to authorized users.

Store physical properties separately from their listings, and track property availability separately from publication status. Each approved publication lasts exactly 360 hours from publication in UTC. Public searches and public detail must require a published listing, an allowed availability status, and `expires_at > now`, including when the scheduler is delayed. Edits preserve expiration. A new publication window requires an explicit renewal request and approval.

## Legacy compatibility

- Phase 08 adds [private seeker preferences and historical onboarding](docs/seeker-preferences.md) with numeric user ownership and UUID target locations.

- Phase 07 extends legacy media with private managed property images and per-listing moderation snapshots. See [property media](docs/property-media.md) and [media OpenAPI](docs/openapi-media.json).

- Phase 06 adds separately moderated listings. Legacy UUID public reads use the same publication, expiry and advertiser eligibility scope as the listing API. See [the listing lifecycle](docs/listing-lifecycle.md) and [listing OpenAPI](docs/openapi-listings.json).

- Phase 05 adds authenticated physical-property management under `/api/v1/advertiser/properties`. See [the property domain and legacy upgrade guide](docs/property-domain.md) and [property OpenAPI](docs/openapi-properties.json).

- Preserve the numeric `users.id` used for authentication and the unique `users.uuid` referenced by legacy real estate rows. Preserve UUID primary keys and references for existing records, including properties and locations, as well as published API identifiers used by existing clients.
- Keep the legacy `roles` table distinct from Spatie's `permission_roles`. Reconcile legacy companies and developers with organization membership before relying on mapped records for access. Scope permission checks to active membership and avoid granting authority through unreviewed backfills.
- Use additive migrations to introduce fields, tables, and links. Before switching callers, validate backfills on isolated data, verify counts and referential integrity, and document the mapping, rollout, and recovery steps. When separating properties from listings, account for existing property routes, media, and property-based favorites. Preserve existing behavior and IDs during the transition while enforcing the publication and privacy rules on public routes.
- Preserve existing data and functionality. Keep credentials and secrets out of documentation and logs. Never run `migrate:fresh`, `db:wipe`, or destructive commands against real data.

## Phase workflow

1. Read `AGENTS.md`, this file, migrations, models, routes, tests, and dependency manifests. Check installed versions and working-tree status.
2. Identify conflicts and dependencies. Present a concise plan and implement only the requested phase.
3. Keep controllers thin. Use Laravel Form Requests, API Resources, Policies, Enums, and Actions or Services where appropriate. Protect multi-step operations with database transactions. Use constraints and indexes to enforce data integrity and support queries.
4. Run relevant and regression tests in an isolated database. Review authorization, data exposure, and database consistency. Update technical documentation and OpenAPI when API behavior changes.
5. Report changed files, migrations, endpoints, actual test results, and remaining risks. Explain technical decisions, Laravel concepts, and manual review steps in Arabic. Keep code, identifiers, and technical documentation in English. Stop after the requested phase.

Phase 09 extends [public search](docs/listing-search.md) and adds [private matching](docs/property-matching.md).

Phase 10 adds [listing favorites and contact requests](docs/favorites-and-contact-requests.md). It preserves the UUID-based physical property favorites and uses each contact request as a lead with private notes and audited transitions.

Phase 11 adds [verification](docs/verification.md), [listing reports](docs/listing-reports.md), [marketplace notifications](docs/notifications.md) and [trust audit history](docs/audit-logging.md). Run AuthorizationSeeder during rollout and start the marketplace database worker after applying migrations.

Phase 12 adds the [platform administration panel](docs/admin-panel.md) for existing moderation and trust workflows.

Phase 14.5 separates marketplace and platform sessions, documents protected route families and limits global administrator provisioning. See [the authorization recovery checkpoint](docs/phase-14-5-authorization.md).

Phase 17.3 adds scoped organization reads and a contact decision workflow. See [the partial acceptance report](docs/phase-17-3-backend.md).

Phase 17.5 adds recipient-targeted contact notifications and shared frontend action feedback. See [contact notifications](docs/phase-17-5-contact-notifications.md).
