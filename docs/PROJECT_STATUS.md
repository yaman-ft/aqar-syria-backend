# Project status — Phase 00

Audit date: 2026-12-05. Scope: the available Laravel working copy, local dependency installation, and isolated SQLite. Deployment settings, real records, Git history, and PostgreSQL behavior remain unverified.

## Runtime and dependencies

| Group | Installed versions |
| --- | --- |
| Runtime | PHP 8.5.13, with PDO SQLite and PDO PostgreSQL |
| Application | Laravel 13.43.0, Sanctum 4.5.0, Spatie Permission 8.5.1, Tinker 3.2.0 |
| Development | Faker 1.24.1, Boost 2.10.4, Pail 1.3.0, Pao 1.1.6, Pint 1.32.3, Mockery 1.6.15, Collision 8.9.6, PHPUnit 12.5.45 |

`composer.lock` is present. Filament is absent. The npm manifest declares Vite and Tailwind CSS 4. Installed frontend dependencies and the Angular application are outside this baseline. PHP currently resolves to a runtime nested under ignored private storage.

## Capability matrix

| Capability | State | Evidence / gap |
| --- | --- | --- |
| Public property browse and detail | Implemented, legacy | Read-only UUID endpoints with basic filters, cache, ETag and status allowlist. Publication expiry and field privacy require work. |
| Account and session foundation | Partial | Register seeker/owner, login/logout, current user, signed verification, reset broker and rate limiters. See reset, CSRF and account-state gaps below. |
| Profiles and organizations | Partial | Profile, organization and unique membership tables and models. Organization policy, invitations, scoped roles and assignment enforcement are missing. |
| Reference data | Partial | Legacy UUID locations. Countries, currencies, type/attribute/amenity catalogs and APIs are missing. |
| Property authoring and media | Partial | Legacy models, fixtures and media links. Authorized CRUD, private upload workflow and validation are missing. |
| Listings and moderation | Missing | Legacy properties combine publication and availability status. Separate listings, moderation, 360-hour expiry, renewal, history and scheduler are absent. |
| Seeker workflow | Partial | Legacy property favorites and reviews exist as relations. Preference onboarding, favorites API, lead/contact requests and entitlement rules are missing. |
| Administration, reporting and verification | Missing | No Filament, admin provisioning workflow, document authorization, or moderation/report API. |
| Legacy future-scope records | Schema and fixtures | Developers, projects, phases, payment plans, 360 tours, smart alerts and custom notifications have no corresponding HTTP workflows. |

## Authentication and security findings

- **Release blocker — reset delivery.** Rendering the default reset notification in isolation reproduced `Route [password.reset] not defined`. The project has no custom reset URL callback. The generic controller message does not cover notification exceptions. Reset also lacks explicit remember-token rotation and a documented session revocation policy. Verify email delivery and the SPA reset round trip.

- **Release blocker — exposure and visibility.** Public detail returns the entire legacy `location` JSON and description. A fixture uses coordinate fields, so precise private coordinates can pass through that shape. Existing records and descriptions were not inspected. Redis or other shared caches would preserve the current response shape, and the 30-second collection cache can serve stale visibility. Enforce one eligibility query and an allowlisted resource before public rollout.
- **High — SPA perimeter.** `statefulApi()` runs on v1 routes; login, logout and me also explicitly use the web stack. Register and reset rely on Sanctum's stateful request detection for browser session/CSRF middleware. Verify the actual browser origin, session and XSRF behavior, including missing/mismatched CSRF and unsupported origins. Framework CORS defaults have wildcard origins and credentials disabled. The login test does not establish a real browser CSRF round trip.
- **High — identity consistency.** Registration validates uniqueness before lowercasing and has no transaction covering account, profile and role writes. Make normalized uniqueness consistent with the production database, make those writes atomic and dispatch verification after commit. Login always requests remember-me. Login checks active status, while the existing me route checks only the web guard; suspension enforcement for existing sessions is absent. The model lacks `SoftDeletes` despite the column. Legacy `is_verified` differs from `email_verified_at`.
- **High — authorization foundation.** No application policies or tenant middleware. Spatie Teams is disabled and global roles do not represent scoped company authority. Membership model relationships include inactive rows. Define active membership and organization checks centrally before adding tenant writes. Add verified-email enforcement to protected marketplace operations and a verification resend workflow.
- **Environment.** The example deliberately uses local debug, SQLite, database-backed sessions/cache/queue, insecure local cookies, SameSite Lax, and the log mailer. Configure production HTTPS/Secure cookies, origin settings or a same-origin proxy, mail delivery, and disabled debug. Do not send live signed URLs or reset links through the log mailer.

## Git and sensitive-file baseline

- `git status --short --branch`, `git branch -avv` and `git remote` each reported that the directory is not a Git repository. The working directory has no `.git`. Current branch, remotes, tracked files, history and existing uncommitted changes cannot be established. Treat the current files as potentially containing uncommitted work.
- Root and nested ignore rules exclude `.env`, selected environment variants, vendor, build/cache output, `database/*.sqlite*`, keys under storage and payloads under the private/public storage trees. Local `.env`, SQLite and private tool files exist. The root patterns do not cover every environment suffix, dump format or key format outside storage. Ignore rules are not retroactive.
- A filename-only source scan flagged a license-key-like comment in `routes/api.php`. Its validity and Git exposure are unknown. Review with the owner and remove or revoke it if applicable before staging the source. Never copy its value to an issue or commit message. Review `.npmrc`, `.mcp.json`, any env variants, SQL dumps, key formats and document locations before staging. The limited scan is not evidence that the source or history is secret-free.
- Preserve this directory. Recover the authoritative checkout separately, confirm the branch and remote without printing credentials, and compare the copies. Inspect staged paths with `git diff --cached --name-only` and candidate ignore rules with `git check-ignore -v`. Scan tracked files, staged content and history using redacted output. Stage reviewed, explicit paths on a dedicated audit branch. Repository initialization, staging, commits and pushes were not performed.

## Executed checks

| Check | Result |
| --- | --- |
| `php artisan route:list -vv` | Success, 14 routes in the testing environment |
| `php artisan migrate:status` on blank SQLite memory DB | Migration table not found, expected for a fresh process with no schema |
| `php artisan migrate --force` then `php artisan migrate:status` | All 10 migrations ran in batch 1 on a newly created temporary SQLite file. The temporary file was removed. |
| PHPUnit | 8 passed, 30 assertions, isolated SQLite memory database |

Testing used array sessions, cache and mail, synchronous queue, and explicit SQLite configuration. No application database was reset or queried. The suite has four auth feature tests, two legacy data tests, one root response test and one placeholder unit test. It exercises data relationships and the SQLite account UUID backfill, with no PostgreSQL, browser CSRF/CORS, reset or verification round-trip, tenant isolation, public field privacy, or listing lifecycle coverage. Separate in-memory probes reproduced the default seeder's UUID constraint failure and the missing reset notification route.

Phase 12 adds the [Filament administration panel](admin-panel.md) for platform administrators.
