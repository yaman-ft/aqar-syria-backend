# Phase 15.1 backend

## Verification queue

The reproduction submitted a document through the authenticated verification API and received HTTP 201 with `pending_review`. The same row appeared in the Filament verification resource. The dashboard registered only the statistics widget and had no recent verification queue. Its pending statistic linked to the generic list. This establishes the dashboard gap on the reviewed code. The deployed database and permissions were unavailable for comparison. On deployment, compare the effective database configuration used by the API, panel and worker, and verify that the reviewer has `platform.panel.access`, `platform.admin.access` and `platform.verifications.review`.

The resource defaults to pending requests, supports searchable applicant names and request IDs, and provides status, verification type, submission date, applicant and reviewer filters. Choose a different status or clear the classification to review history. Dashboard cards and the navigation badge use the same pending scope. The recent queue presents the request identifier, verification type and submission time. The review page includes the applicant, subject, decision, reviewer and authorized attachment links.

Platform decisions call `ManageVerification`. It rechecks current authority and independent review, locks the subject and request, and atomically saves the decision, audit row and durable notification event. Organization requests update `organizations.verification_status`. Identity and property verification are derived from the verified request. Organization applications, listing publication and account roles continue to follow their separate workflows.

The scheduler enqueues committed outbox records and the existing marketplace worker creates applicant notifications. Run `php artisan schedule:run` on the existing schedule and supervise `php artisan queue:work marketplace --queue=marketplace`. The event key and processed marker protect against redundant delivery processing. Email runs in a separate retryable job. Its failure leaves the decision and database notification committed. The authenticated notification API returns the event type and transition without attachment metadata or the review reason.

## Dashboard definitions

| Metric | Definition |
| --- | --- |
| Current totals | All registered users and active users by account status, authorized listing and review counts, active and pending organizations, pending listing renewals and verification requests, open or under-review reports |
| Public listings | Canonical `Listing::publiclyVisible()` query, including the expiration boundary and advertiser and property eligibility |
| Expired listings and listing-status chart | Listings stored as expired plus rows still marked published whose expiration is at or before the current instant. Other statuses retain their current values |
| New registrations and contact requests | Current rows created during the chosen period |
| Registration and contact charts | Daily counts for 7, 30 and 90 calendar days, including today. Monthly counts for 12 calendar months, including the current month |
| Listing publication chart | Latest saved publication timestamp per current, non-deleted listing during the chosen period |
| Verification chart | Current request counts by pending review, verified, rejected and revoked |
| Governorate chart | Physical properties by Syrian governorate ID via the typed location, parent or grandparent. Includes mapped properties regardless of listing state and omits properties without a canonical governorate |

The default period is 30 days. Period boundaries and time buckets are UTC. Missing time buckets are filled with zeros. Current totals do not represent historical snapshots. Widgets use bounded date windows and database aggregates, with no background polling. Verification, user and property data use the corresponding resource permission checks.

## Frontend handoff

### Verification

Use the existing stateful session and CSRF flow. An active, email-verified account can submit multipart `documents[]` to the following routes.

| Type | Submission route |
| --- | --- |
| Identity | `POST /api/v1/me/verifications` |
| Organization | `POST /api/v1/organizations/{organization}/verifications` |
| Property | `POST /api/v1/advertiser/properties/{property}/verifications` |

Successful submission responds with HTTP 201 and `data.status=pending_review`. The request shape contains `id`, nullable `user_id`, `organization_id` and `property_id` with exactly one populated, `status`, nullable `reason` and `reviewed_at`, and `created_at`. Submission and detail include `documents` with `id`, `mime` and `size` in bytes. Use `GET /api/v1/me/verifications` for receipts and `GET /api/v1/me/verifications/{verification}` for detail. The receipt list accepts `status`, `page` and `per_page`. Status values are `pending_review`, `verified`, `rejected` and `revoked`.

Use `GET /api/v1/verifications/{verification}/documents/{document}` for an authorized attachment download. The endpoint returns an attachment with `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff` and a sandbox CSP. Each request checks current subject authority and the document-to-request relationship.

The Filament review routes are `/admin/verification-requests` and `/admin/verification-requests/{record}`. Platform decisions in the existing authenticated admin API use `POST /api/v1/admin/verifications/{verification}/{approve|reject|revoke}`. Reject and revoke require a trimmed `reason` of 3 to 1000 characters. Decisions require the dedicated administrator session. A stale transition returns 409 and a forbidden review returns 403. Use `GET /api/v1/me/notifications` for applicant updates with `type=verification` and `transition=verified|rejected|revoked`, then reload the verification resource.

### Locale

The Filament panel uses Arabic and RTL by default. `ADMIN_LOCALE=en` selects English and LTR at deployment. The middleware restores the application locale after the panel request, and the marketplace session and API contract are independent. Cairo remains the existing Arabic panel font because the backend has no approved local Tajawal asset. The English panel uses Inter.

### Locations and map

Discover Syria's key through `GET /api/v1/countries` using code `SY`. Get the governorates from `GET /api/v1/locations?country_id={id}&type=governorate`. The reference response supplies UUID `id`, stable `code`, `parent_id`, `location_type`, and `name_ar` and `name_en`. The existing idempotent seeder supplies all 14 Syrian governorates on a clean database. The test seeds twice and verifies the reported governorate count, bilingual labels and common canonical parent. The deployed catalog was not audited. Investigate inactive, conflicting or duplicate canonical records before changing them.

Pass the chosen governorate UUID as `location_id` or in `location_ids[]` to `GET /api/v1/listings` and `GET /api/v1/listings/map`. The canonical search includes eligible descendants. The map requires `north`, `south`, `east`, and `west`. Bounds are inclusive, within geographic coordinate limits, and must have positive dimensions. `limit` defaults to 100 and accepts 1–200. Read `meta.limit` and `meta.truncated` with the marker array.

Map markers expose listing `id` and `slug`, `price`, `currency_id`, `purpose`, `rental_period`, `property_type_id`, and `public_latitude` and `public_longitude` from the trusted approximate center. The additive `cover_image` field is null or the reviewed image object with `id`, `alt_text`, `is_cover`, `sort_order`, `width`, `height`, `url` and `thumbnail_url`. Use the public thumbnail route with the API origin. The listing detail and media routes enforce public eligibility when called.

## Schema and rollout

No migrations or new dependencies are required. The existing verification status and submitter indexes support the pending queue and receipt queries. Period analytics use grouped queries and the governorate chart traverses at most two parent links. Check query plans with deployment-sized data before adding indexes or persistent caches. Run the existing private-storage controls and administrator MFA setup. See [verification](verification.md), [map search](listing-search.md), and the [administration panel](admin-panel.md).

## Acceptance evidence

The browser suite used Chrome against the actual Laravel server and an isolated PostgreSQL application database. It obtained Sanctum cookies, checked that submissions without CSRF tokens received 419, and submitted multipart documents. The admin signed in separately, opened the filtered pending queue, inspected an authorized attachment, approved a request and rejected another. The applicant's API showed the resulting statuses and one matching notification for each decision after the scheduler and marketplace worker ran. The database audit rows recorded the expected decision and reviewer. An unrelated applicant received 404 for the other applicant's attachment. Mandatory MFA remains covered by the existing authorization regression tests. The browser fixture used the local optional-MFA setting.

The mobile RTL dashboard showed zero remaining pending requests after the decisions. All four date range selections completed through the Livewire endpoint with HTTP 200.

The final isolated regression run used PHP 8.5.13, Laravel 13.43.0, Filament 5.12.7 and the local PostgreSQL 19 test build. With the disposable database name `aqar_test_phase151_final`, `AQAR_DISPOSABLE_POSTGRES=1` and an isolated Laravel storage path, `php -d extension=gd -d extension=exif vendor/bin/phpunit` passed 144 tests and 1,499 assertions. The targeted PostgreSQL run of VerificationDashboardTest, AdminPanelTest, TrustAndNotificationsTest, PostgresPropertyConcurrencyTest, ListingSearchTest and PropertyMediaTest passed 46 tests and 500 assertions before the final suite.

`php vendor/bin/pint --test` passed for the phase's changed PHP files. The repository-wide check reported pre-existing formatting issues in `MarketplaceNotificationRecipients.php`, `VerificationController.php` and `SeekerPreferencesTest.php`. `git diff --check` passed. `composer audit --locked --format=json` exited 1 with 58 advisories in 13 existing locked packages, including 12 high-severity advisories. Review these advisories and verify the deployment environment before release.

The six PNGs are in `storage/app/private/phase151-tools/screenshots/`.

| File | View |
| --- | --- |
| `01-arabic-dashboard.png` | Arabic RTL dashboard |
| `02-dashboard-charts.png` | Dashboard with all six charts |
| `03-verification-list.png` | Pending verification resource |
| `04-verification-details.png` | Verification review details and attachment link |
| `05-approval-confirmation.png` | Approval dialog |
| `06-rejection-dialog.png` | Rejection dialog with required reason |

During the initial browser setup, PowerShell declined to load the environment script and the Laravel CLI fell back to the existing SQLite configuration. Migration reported that nothing was pending. AuthorizationSeeder and ReferenceDataSeeder ran on that SQLite database. AuthorizationSeeder synchronizes canonical role permissions and the reference seeder can fill missing catalog entries or reconcile its specifically mapped legacy location. The pre-run row state was unavailable, so the exact differences are unknown. The successful browser setup verified the PostgreSQL driver and expected database inside Laravel before running migration or seeding.

## Phase files

- Verification domain and API: `app/Actions/ManageVerification.php`, `app/Models/VerificationRequest.php`, `app/Http/Requests/TrustRequest.php`.
- Verification panel: `app/Filament/Resources/VerificationRequestResource.php`, `app/Filament/Pages/ViewVerificationRequest.php`, `app/Filament/Widgets/PendingVerifications.php`.
- Dashboard: `app/Filament/DashboardMetrics.php`, `app/Filament/Pages/AdminDashboard.php`, `app/Filament/Widgets/MarketplaceStats.php`, `app/Filament/Widgets/MarketplaceChart.php`.
- Panel localization and navigation: `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/Pages/SystemHealth.php`, `app/Filament/Resources/{Admin,Listing,ListingRenewal,ListingReport,Organization,OrganizationApplication,Property,TrustAuditEntry,User}Resource.php`, `lang/ar.json`, `lang/ar/validation.php`, `config/admin.php`, `.env.example`.
- Map: `app/Http/Controllers/PublicListingController.php`, `app/Models/Listing.php`.
- Regression tests: `tests/Feature/VerificationDashboardTest.php`, `tests/Feature/ListingSearchTest.php`, `tests/Feature/PropertyMediaTest.php`.
- Documentation: `docs/phase-15-1-backend.md`, `docs/admin-panel.md`, `docs/listing-search.md`, `docs/verification.md`, `docs/openapi-search.json`, `docs/openapi-verifications.json`.
