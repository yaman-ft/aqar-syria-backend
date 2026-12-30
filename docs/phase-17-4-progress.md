# Phase 17.4 progress

## Milestone A — backend account architecture

Status: Milestone A complete; Phase 17.4 overall pending Milestones B–D.

### Completed in this milestone

- Added persistent nullable `users.account_category` without changing historical records.
- Public registration still accepts only `seeker`, `owner`, and `company`; new registrations persist their account category.
- Added server-side compatibility checks for personal, company, employee, developer and platform-admin identities.
- Personal and mixed accounts are denied organization applications, organization context selection and organization resource access.
- Added read-only `accounts:diagnose-compatibility` command and `legacy_conflict` account state.
- Added dedicated employee invitation inspection and registration endpoints. Registration creates an independent employee user and scoped `company_employee` membership atomically, rejects incompatible existing identities, and dispatches email verification.
- Added `POST /api/v1/employee-invitations/decline` for token-authenticated decline without account creation.
- Added authoritative account category/state fields and filtered workspaces to `GET /api/v1/me`.
- Added Filament user-resource account category/state/membership visibility.

### Changed files

Changed files: `app/Actions/ManageOrganization.php`, `app/Actions/ManageOrganizationInvitations.php`, `app/Actions/RegisterUser.php`, `app/Actions/RegisterInvitedEmployee.php`, `app/Authorization/AccountCompatibility.php`, `app/Console/Commands/DiagnoseAccountCompatibility.php`, `app/Enums/AccountCategory.php`, `app/Filament/Resources/UserResource.php`, `app/Http/Controllers/OrganizationApplicationController.php`, `app/Http/Controllers/OrganizationContextController.php`, `app/Http/Controllers/OrganizationInvitationController.php`, `app/Http/Requests/InspectEmployeeInvitationRequest.php`, `app/Http/Requests/RegisterEmployeeRequest.php`, `app/Http/Requests/StoreOrganizationApplicationRequest.php`, `app/Http/Resources/UserResource.php`, `app/Models/OrganizationInvitation.php`, `app/Models/User.php`, `app/Policies/OrganizationPolicy.php`, `app/Policies/PropertyPolicy.php`, `database/migrations/2026_12_30_000001_add_account_category_to_users.php`, `routes/api.php`, `docs/account-architecture.md`, `docs/account-onboarding-contract.md`, `docs/employee-invitation-registration-contract.md`, `docs/openapi-auth.json`, this progress file, and the focused/regression tests under `tests/Feature/`.

Test results: focused account/organization/invitation/property/authorization run 38/38 passed, 507 assertions. Final full backend run 161 tests, 154 passed, 7 skipped, 0 failed. Changed PHP files passed targeted Pint. `git diff --check` passed and all `docs/*.json` files parsed successfully. `accounts:diagnose-compatibility --json` executed read-only successfully against the configured local database.

### Pending in Milestone A

- Filament currently exposes category/state/conflict information and has no ordinary user-role editor; explicit audited remediation actions remain to be designed and implemented.
- The existing assignment and membership policy tests pass; dedicated employee capability administration and audited revocation UX remain pending.
- The authentication OpenAPI and account contracts are updated; a broader generated/validated OpenAPI bundle and API examples remain pending.
- Isolated disposable PostgreSQL and real browser acceptance were not run in Milestone A.
- Angular is intentionally unchanged.

## Milestone C — backend geographic reference data

Status: complete. The CA bundle was maintained and verified, the real remote dry-run passed, and the reviewed reference import was applied to the configured local SQLite database. No destructive database command was used.

### Completed in this milestone

- Expanded the location enum and database hierarchy to support country, governorate, district, subdistrict, city, town, village, neighborhood and source-conservative locality records.
- Added an additive forward migration that preserves UUIDs, existing codes, legacy city → district links and the one-root-per-country invariant on SQLite and PostgreSQL paths.
- Added `geography:import-reference`, dry-run by default, transactional with `--apply`, source-schema validation, expected Syrian counts, pinned OpenSyria v0.1.5 SHA-256 checks, and GeoNames country import with ICU Arabic labels/fallbacks.
- Added the reviewed source manifest for OpenSyria/OCHA, GeoNames and the available geoBoundaries ADM1 file. Existing boundary validation remains governorate containment only; no lower-level boundary was inferred.
- Added the public API contract enum values and updated the reference/geography documentation.
- Preserved legacy canonical IDs while importing the 14 governorates, 62 districts, 272 subdistricts and source-supported populated-place hierarchy through the importer. Unclassified populated places remain `locality`; no finer label is invented.

### Changed files in Milestone C

`app/Console/Commands/ImportGeography.php`, `app/Enums/LocationType.php`, `app/Models/Location.php`, `database/migrations/2026_12_30_000002_expand_location_hierarchy.php`, `docs/REFERENCE_DATA.md`, `docs/openapi-reference-data.json`, `docs/public-location-contract.md`, `resources/geography/README.md`, `resources/geography/source-manifest.json`, `tests/Feature/Phase173GeographyTest.php`, and the invalid-type expectation in `tests/Feature/ReferenceDataControllerTest.php`.

### Test results

- Focused geographic/reference regression: **15 tests passed, 164 assertions, 0 failures**.
- PHP lint passed for all Milestone C PHP files.
- Pint check passed for all Milestone C PHP files.
- OpenAPI and source-manifest JSON parsing passed; `git diff --check` passed.
- The CA bundle was downloaded from the official cURL CA source, SHA-256 verified as `e356a5219f234da64b8589947e3a6f1ed9fc0906358c8d354d804bf3c0ff2f12`, and configured only in the project-local PHP 8.5 ini.
- The real remote dry-run passed: **252 countries, 14 governorates, 62 districts, 272 subdistricts, 7,605 localities**.
- The transactional local `--apply` import passed with the same counts. API verification returned 252 countries and 14 governorates; child records returned their expected hierarchy type.

### Remaining requirements

- Production deployment still requires the operator to review the pinned source manifest and run the importer against the intended deployment database.

## Milestone D — frontend geographic integration and final acceptance

Status: complete for the approved workspace acceptance scope.

### Completed

- Reused the backend location contract in Angular models and added bilingual labels for all supported hierarchy levels.
- Updated public search and seeker preferences to browse all non-terminal geographic levels and stop at `neighborhood`/`locality`.
- Updated the owner property selector to paginate large child sets and restrict selectable property references to backend-supported `city`/`district` levels.
- Preserved the existing Leaflet map and public location privacy behavior; no exact private property coordinates were exposed.
- Completed full frontend build, lint, formatting, unit tests and Chrome headless browser smoke acceptance for `/`, `/map` and `/auth/signup`.

### Changed frontend files

`src/app/core/api/api.service.ts`, `src/app/core/api/models.ts`, `src/app/core/auth/auth-permissions.spec.ts`, `src/app/core/auth/auth-permissions.ts`, `src/app/core/auth/auth.guard.ts`, `src/app/core/locale.ts`, `src/app/features/account/account.routes.ts`, `src/app/features/account/workspace-layout.ts`, `src/app/features/organizations/employee-dashboard.ts`, `src/app/features/organizations/employee-workspace.ts`, `src/app/features/organizations/employee.routes.ts`, `src/app/features/organizations/invitation-response.ts`, `src/app/features/organizations/organization-api.spec.ts`, `src/app/features/owner/owner-api.ts`, `src/app/features/owner/property-editor.html`, `src/app/features/owner/property-editor.ts`, `src/app/features/public/location-hierarchy.spec.ts`, `src/app/features/public/location-hierarchy.ts`, `src/app/features/public/market.models.ts`, `src/app/features/public/search-form.ts`, `src/app/features/seeker/preference-form.html`, `src/app/features/seeker/preference-form.ts`, `docs/phase-17-4-frontend.md`.

### Final test results

- Full backend regression: **165 tests, 158 passed, 7 skipped, 0 failed, 1,737 assertions**.
- Focused geographic/reference regression: **15 passed, 164 assertions**.
- Frontend tests: **14 files, 95 tests passed**.
- `npm run build`, `npm run lint`, and `npm run format:check`: passed.
- Chrome headless smoke: rendered `/`, `/map` with search and map components, and `/auth/signup` with the registration form; no fatal render error was observed.
- API handoff verification: `GET /api/v1/countries` returned 252 records; Syria governorates returned 14; child locations returned hierarchy-specific `location_type` values.

### Final blockers and risks

- The full suite retains the existing seven skipped tests; none failed.
- A production deployment import and a real authenticated employee/property browser journey still require deployment credentials/data and should be run by the release operator.
- Lower-level geographic boundaries were not inferred; the source manifest records the available boundary coverage.

## Phase 17.4 final status

Milestones A, B, C and D are complete for this workspace. No push, merge, main-branch change, or Phase 18 work was performed.
