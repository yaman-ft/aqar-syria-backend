# Phase 17.3 backend checkpoint

Starting revision `fd1699c9cc3a98494dcb53e076d519e010d1f9db`. Frontend inspected at `089a42df1444c28545f5f80c861c38316011549c`. The workspace and listing editor filter some general advertiser pages after pagination.

| Requirement | Endpoint or action | Authorization / evidence | Status |
| --- | --- | --- | --- |
| Company onboarding and Filament application review | register, organizations, existing Filament applications | RegistrationIntent and existing platform review / CompanyRegistrationTest | Implemented |
| Tenant lists and dashboard | organization properties, listings, renewals, inbox, dashboard | OrganizationPolicy plus existing per-domain scopes / FavoritesAndContactsTest | Partial dashboard |
| Organization property CRUD and preview | advertiser properties | PropertyPolicy and SaveProperty / ManagePropertyControllerTest | Existing |
| Property media and reviewed images | advertiser property media and public listing media | PropertyPolicy and existing media services / PropertyMediaTest | Existing |
| Listing editing, moderation, history, expiry and renewal | advertiser listings and platform moderation | ListingPolicy and ManageListing / ListingLifecycleTest | Existing |
| Members, role changes, invitations, reissue | organization members and invitations | OrganizationPolicy / OrganizationsTest and OrganizationInvitationsTest | Partial |
| Assignments | existing property and listing assignment routes | Tenant locks and existing assignment authorization / OrganizationsTest and ListingLifecycleTest | Partial |
| Verification | existing organization submission and private document routes | Trust workflow / TrustAndNotificationsTest | Partial |
| Contact decisions | advertiser contact decision and seeker detail | ContactRequestPolicy and locked transition / FavoritesAndContactsTest | Implemented in code |
| Contact abuse oversight and assignment notifications | existing outbox and platform resources | Dedicated contact abuse and assignment workflows require further work | Partial |
| Project and unit workspace | no verified secure organization-scoped contract | Requires separately scoped work | Missing |

Remaining Phase 17.3 work includes dashboard recent activity, member search and detail, invitation revocation, per-membership capability administration, property assignment history and employee indexes, full organization verification oversight, Filament contact oversight and abuse actions, and the complete two-tenant real integration run. No project or unit subsystem is introduced.

See [organization management](organization-management-contract.md) and [contact approval](contact-approval-contract.md).

## Verification

- PostgreSQL 17.12 disposable full regression passed 158 tests and 1,745 assertions. The subsequent focused run after adding receipt and personnel coverage passed 10 tests and 172 assertions on a second verified database.
- Isolated SQLite full regression passed 151 tests and 1,699 assertions, with seven PostgreSQL-specific tests skipped. This run preceded the final receipt and personnel assertions.
- Laravel HTTP tests used real database state. A scoped fixture returned one tenant listing and total despite a newer personal listing. The contact fixture denied an unrelated decision, rejected missing consent, returned the approved WhatsApp link on the requester detail and removed it after revocation.
- Full browser and two-tenant Filament acceptance remains unexecuted. Changed PHP files passed Pint. Full-repository Pint reported three existing formatting failures. OpenAPI files parse as JSON and git diff --check passed.
- Composer audit found 67 advisories in 17 locked packages.

Status: **PARTIAL**.
