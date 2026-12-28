# Phase 17 backend checkpoint

Starting revision `d0275d022fe2a07cd581c570000179ec2bce1820` on `foundation-auth-updates`.

| Defect | Confirmed code path | Correction or status |
| --- | --- | --- |
| Marker missing and detail has no point | For a published listing on a confirmed district without its own curated point, both readers required the selected district's own center. Private-only records are suppressed by design. | Select the confirmed parent city's curated center when the confirmed district lacks one. Test the same fixture through both HTTP endpoints and verify precedence when a district center exists. |
| Consent-based workflow unavailable | Existing creation requires consent to share the seeker's email immediately. Existing states track CRM follow-up. | Pending. The approval workflow needs an independent state and explicit recipient disclosure consent before an approved channel can be released. |
| Unread counts and delivery | A dedicated unread-count route and a transactional outbox exist. | Worker, recipient and unread-count integration acceptance is pending. |

See the [public location contract](public-location-contract.md). No schema migration was introduced in this checkpoint.

The read-only frontend revision `a34d81c7d7583dde13eb3f92cf40fe06040090e6` defaults property visibility to private and offers an explicit approximate option. Both its map and detail readers consume the existing decimal-string fields. The frontend source was unchanged.

The catalog seeder does not populate curated public centers. Deployment acceptance requires verifying the actual affected property's visibility and whether its selected district or parent city has a client-approved center. This checkpoint does not backfill production locations.

The targeted PostgreSQL run verified driver `pgsql` and database `aqar_test_phase17` before testing. The listing search, property media, organizations, invitations, favorites and contacts, and trust and notifications tests passed with 49 tests and 673 assertions. The new HTTP case expects a published district listing's marker and detail to return `"33.51", "36.29"` from the city center. After giving the district a distinct center, the city-only bounding box excludes the listing. Pint on changed PHP files and `git diff --check` passed. Composer audit exited 1 with 59 advisories in 13 locked packages.

The full SQLite regression run passed 146 tests, skipped seven PostgreSQL-specific tests and reported 1,560 assertions. A focused rerun after adding suspended-listing and unconfirmed-district assertions passed both map tests with 31 assertions.

The full PostgreSQL regression run passed all 153 tests with 1,606 assertions on the same verified disposable database.
