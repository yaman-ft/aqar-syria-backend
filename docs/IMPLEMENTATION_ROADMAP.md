# Implementation roadmap

The two-month, $2500 delivery uses a single developer and prioritizes P0. Each phase requires explicit authorization. Estimates are planning guidance within that envelope.

| Phase | Delivery order | Acceptance gate |
| --- | --- | --- |
| 00 — Audit | Recover the authoritative checkout separately and reconcile current files before creating a branch. | Five audit documents, reproducible SQLite baseline, and known Git and deployment limitations. Git provenance still needs the original repository. |
| 01 — Foundation and authentication | Normalize email, make registration atomic, fix SPA reset delivery, define verification and active-session behavior, and wire initial policies. Keep v1 consumers compatible. | Browser cookie/CSRF flow, reset and verification, normalized duplicates, inactive-account and privilege tests. Establish isolated PostgreSQL verification. |
| 02 — Reference data | Extend UUID locations additively. Add currencies, property types, attribute definitions/options and amenities. | Validate Arabic reference data with client. Reject mixed-currency comparison and incompatible type/option input. |
| 03 — Properties and publication | Add authorized CRUD and safe media, separate listings, implement moderation/expiration/renewal with shared Actions and Policies, and bridge eligible legacy reads. | Test exact UTC expiry, cache visibility, private fields, explicit renewal, duplicate jobs, concurrent transitions and history. |
| 04 — Seeker | Preference onboarding, basic search, favorites and contact requests. | Validate purpose/type/location and exercise visibility, auth, idempotency and requester/advertiser separation. |
| 05 — Organizations | Authorized organization onboarding, invitation acceptance, scoped membership roles and listing assignments. | Tenant isolation, revoked membership, email-bound single-use invites and last-admin protection. |
| 06 — Admin and verification | Integrate Filament with shared Actions and Policies. Add verification documents and required moderation/reporting. Maintain OpenAPI throughout API work. | Approved secure provisioning, private document controls and consistent authorization between API and admin UI. |
| 07 — Integration and delivery | Rehearse PostgreSQL data transition and recovery, connect Angular, verify production scheduler and complete client acceptance. | Production-equivalent SPA flow, scheduler, HTTPS, mail, backup/restore and data reconciliation. |

Resolve client decisions before publication work: early renewal, moderation of material edits, sale listings for rented properties, allowed availability states, and legacy publication eligibility. Confirm the currency of legacy prices and the permitted disclosure level of historical location data before backfill. Keep reminders and featured placement subject to agreed scope. Defer matching, alerts, CRM, developer projects, billing, AI and 360 workflows until explicitly approved.
