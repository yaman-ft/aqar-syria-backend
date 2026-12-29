# Phase 17.2 backend recovery

Starting branch `foundation-auth-updates`, revision `70eb438d749038e588b28e45f4f2483365c3b91e`. The branch was clean at inspection. Recovery status: **PASS** for both application acceptance scenarios.

## Registration and review

The previous registration request and transaction derived the permitted account types from authorization roles. The new `RegistrationIntent` enum defines public intent. The additive nullable `users.registration_intent` column records it with an allowed-value constraint. The transaction creates the account and personal profile. Personal seeker and owner registrations retain their roles and compatibility labels. Company registration starts without user-level roles and uses the existing cookie session and after-commit verification dispatch.

Verified company applicants use the existing self-profile, organization application, and personal notification policies. Review still checks the independent platform reviewer, locks the application, creates and authorizes the scoped membership in a transaction, and records the review plus the notification outbox event. Approval and document verification remain separate. Resubmission creates a new application under the existing rules. Dedicated website-admin provisioning also treats a recorded registration intent as marketplace affiliation. No historical registration intent or global role changes are inferred.

## Public location reproduction

The PostgreSQL fixture used the seeded Damascus governorate → city → Mezzeh district hierarchy. It confirmed the district and city for the missing-center check, submitted a private point with explicit approximate visibility through the advertiser API, and approved the listing through the moderation endpoint. The property retained its private point and linked to the district. The selected direct relationship and parent fallback both had no trusted center. The approved listing's public detail initially omitted the coordinate pair, and the map returned `{"data":[],"meta":{"limit":100,"truncated":false}}`.

After importing the attributed Damascus city point, the confirmed district resolved the parent center. Advertiser property, advertiser listing preview, personal owner listing preview, seeker detail, and map use the same public projection. The BBox that covers the private point alone excludes the marker. A private property remains publishable and receives no marker.

## Read-only local data report

The configured SQLite development catalog had 14 Syrian governorates, one city and one district under Damascus, zero trusted cities, and zero usable district centers. The other 13 governorates had no supported subordinate locations. Two approximate properties (six otherwise publicly eligible listings) selected `sy-latakia-governorate`. They are excluded as unsupported because their reference is a governorate. Their correct city or district cannot be determined from that reference. The configured database contained two organization applications and one organization membership. One historical personal owner had an active organization membership. The inspection used SQLite query-only mode. No deployed PostgreSQL catalog was queried.

Run `php artisan geography:audit-public-locations` on the intended deployment database under read-only access. Review the correct city/district for each affected property with its advertiser and add missing reviewed reference rows if needed. Import curated centers in dry-run mode first, then explicitly apply only reviewed mappings. Have the authorized advertiser select the correct reference if a property's current reference is insufficient. Verify the resulting projection through the actual API. Preserve owner and organization memberships on ambiguous historical accounts.

## Sanitized API excerpts

In the excerpts, generated identifiers are omitted or redacted and only relevant fields are shown. Passwords, signed verification URLs, cookies, and any stored private coordinates are excluded.

```http
POST /api/v1/register
Content-Type: application/json

{"first_name":"Demo","last_name":"Applicant","email":"applicant@example.test","password":"[redacted]","password_confirmation":"[redacted]","account_type":"company"}
```

```json
{"data":{"registration_intent":"company","email_verified_at":null,"authorization_roles":[],"available_workspaces":[],"organization_application":null},"message":"Account created. Verify your email to continue."}
```

```http
POST /api/v1/organizations
Content-Type: application/json

{"name_ar":"Demo agency","name_en":"Demo agency","organization_type":"agency"}
```

The submit response is 201 with `data.status: "pending"` and `data.verification_status: "unverified"`. After the independent Filament review, `GET /api/v1/me` returns `organization_application.status: "active"`, `available_workspaces: ["organization_workspace"]`, and membership `roles: ["company_admin"]` with `authorization_roles: []`.

```http
POST /api/v1/advertiser/properties
Content-Type: application/json

{"property_type_id":"[integer]","location_id":"[reference UUID]","total_area":120,"location_visibility":"approximate","availability_status":"available","private_latitude":"[redacted]","private_longitude":"[redacted]","attributes":[{"attribute_id":"[integer]","value":"[option ID]"}]}
```

The initial 201 response includes `data.public_location_status: "missing_trusted_center"` for a confirmed location with no curated point. After reference correction, the authorized property response includes:

```json
{"data":{"location_visibility":"approximate","public_location_status":"resolved","public_latitude":"33.51","public_longitude":"36.29"}}
```

Both `GET /api/v1/listings/map?north=34&south=33&west=36&east=37` and `GET /api/v1/listings/{slug}` returned `"public_latitude":"33.51","public_longitude":"36.29"` for the published fixture.

See the [onboarding contract](account-onboarding-contract.md) and [public location contract](public-location-contract.md) for all field names, routing rules, and import steps.

## Verification

The first focused run on verified PostgreSQL 19.0 database `aqar_test_phase172_recovery` passed two integration tests with 91 assertions. The tests used real API routes, PostgreSQL records, and Filament Livewire review. The follow-up focused PostgreSQL run passed five tests with 127 assertions after the dedicated-admin guard and tenant isolation checks were added. The focused SQLite run passed 39 tests with 372 assertions and skipped one PostgreSQL-specific case. The live server returned 419 for a stateful POST carrying an allowed Origin header but neither browser origin proof nor an XSRF token.

In Chrome against the actual Laravel server and verified PostgreSQL database `aqar_test_phase172_browser`, company registration established a cookie session and the delivered verification URL verified that account. The same browser logged out, logged in, and found `company_onboarding`. Submission returned 201, and the pending applicant received 404 for the organization. The administrator approved application 6 in Filament. The subsequent `GET /api/v1/me` and organization switch succeeded:

```json
{"data":{"authorization_roles":[],"available_workspaces":["organization_workspace"],"organization_application":{"id":6,"status":"active","rejection_reason":null},"organization_memberships":[{"id":2,"organization_id":6,"roles":["company_admin"]}]}}
```

In the second Chrome scenario, an owner saved an approximate Damascus city property through the advertiser API using catalog UUID `01a2bf06-5209-7d5c-8437-225ee224dcc8`, property type 6, and zoning attribute 24 with option 29. The listing was submitted and approved in Filament. Before the import the advertiser response reported `unconfirmed_or_inactive_location` for the seeded city, and the published public detail and map had no point. The reviewed import confirmed the reference and supplied its center. The same property returned `public_location_status: "resolved"`, and a verified seeker received identical coordinates in detail and map. The filtered map response was:

```json
{"data":[{"id":2,"slug":"browser-approximate-land-2788-01mazh7na6ba1kbenwd1fssa7h","price":"120.00","currency_id":1,"purpose":"sale","rental_period":null,"property_type_id":6,"cover_image":null,"public_latitude":"33.51","public_longitude":"36.29"}],"meta":{"limit":100,"truncated":false}}
```

A separate property saved and published with private visibility remained available in detail without either public coordinate or a marker. Chrome exercised running Laravel and Filament with real PostgreSQL records and a local log mail transport.

The final full run on verified PostgreSQL 19.0 database `aqar_test_phase172_final` passed all 156 tests with 1,718 assertions. The final full SQLite run passed 149 tests with 1,672 assertions and skipped seven PostgreSQL-specific tests. Pint passed for the changed PHP files. Full-repository Pint identified pre-existing formatting in `MarketplaceNotificationRecipients.php`, `VerificationController.php`, and `SeekerPreferencesTest.php`. OpenAPI JSON parsing and `git diff --check` passed.

Dependency audit reported 64 advisories affecting 16 locked packages and exited 1. Dependency upgrades require separate review.

## Changed files

- `app/Actions/RegisterUser.php`
- `app/Actions/SaveProperty.php`
- `app/Authorization/PlatformIdentity.php`
- `app/Console/Commands/AuditPublicLocations.php`
- `app/Console/Commands/ImportPublicCenters.php`
- `app/Console/Commands/ProvisionWebsiteAdmin.php`
- `app/Enums/AuthorizationRole.php`
- `app/Enums/RegistrationIntent.php`
- `app/Http/Controllers/ListingController.php`
- `app/Http/Controllers/PersonalOwnerController.php`
- `app/Http/Controllers/PublicListingController.php`
- `app/Http/Requests/RegisterRequest.php`
- `app/Http/Resources/ListingResource.php`
- `app/Http/Resources/ManagedPropertyResource.php`
- `app/Http/Resources/PublicPropertyResource.php`
- `app/Http/Resources/UserResource.php`
- `app/Models/Property.php`
- `app/Models/User.php`
- `database/migrations/2026_12_29_000001_add_registration_intent_to_users.php`
- `docs/account-onboarding-contract.md`
- `docs/openapi-auth.json`
- `docs/openapi-listings.json`
- `docs/openapi-organizations.json`
- `docs/openapi-personal-owner.json`
- `docs/openapi-properties.json`
- `docs/openapi-search.json`
- `docs/phase-17-1-backend.md`
- `docs/phase-17-2-backend.md`
- `docs/public-location-contract.md`
- `PROJECT_CONTEXT.md`
- `resources/geography/public-centers.json`
- `routes/api.php`
- `tests/Feature/CompanyRegistrationTest.php`
- `tests/Feature/Phase172PublicLocationTest.php`
