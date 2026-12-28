# Physical property domain

The `properties` table keeps its UUID primary key. New records contain physical facts and authorization references. Price, sale or rent purpose, title and publication status from legacy advertisements remain compatibility data. Public visibility requires a separately approved and currently eligible listing. See the [listing lifecycle](listing-lifecycle.md).

## Legacy data and rollout

| Legacy source | Result |
| --- | --- |
| Property UUID, location UUID, original timestamps | Preserved. Media, property favorites and reviews keep their existing foreign keys. |
| Personal row with `owner_id` | Map `users.uuid` to `users.id` in `owner_user_id`. This grants account-level management when the user has the owner permission. It conveys no evidence of legal ownership. |
| Row linked to a legacy company | Preserve the company and user references and flag the row as unmapped. Review the company-to-organization and membership mapping before granting access. Deleting the legacy company link alone does not grant personal access. |
| Positive legacy `area` | Copy to `total_area`. Nonpositive values remain in legacy `area` for review. Net area remains unknown. |
| Legacy `reserved` or `sold` status | Copy to `availability_status`. All other legacy rows retain unknown availability. |
| Legacy `type`, `rooms` and `age` | Preserve their original values. Sale or rent is advertisement purpose. The physical property type, historical build year, applicable typed room count and other attributes or amenities require review. |
| Legacy location JSON | Preserve it in storage. Exact and approximate fields remain empty, and visibility defaults to private. The JSON is omitted from every API response. |
| Creator, organization and net area | Unknown where the original schema did not record them. A management edit leaves the historical creator unknown. |

Before upgrading, snapshot the database and rehearse the migration against an isolated copy using the production PostgreSQL version. Compare property IDs, row counts, media/favorite/review associations and unmapped rows. SQLite uses Laravel's table rebuild to relax the legacy required columns. PostgreSQL drops only the legacy `NOT NULL` requirements. Run migrations before enabling the management routes and provision the canonical roles with `php artisan db:seed --class=AuthorizationSeeder`. The seeder reconciles the full canonical permission sets. Preserve a verified backup and use a forward fix or backup recovery if reverting after writes.

## Management API

All paths are under `/api/v1/advertiser/properties` and require a verified active first-party SPA session. Get the Sanctum CSRF cookie before write requests. See [OpenAPI](openapi-properties.json) for the request and response schemas.

| Method and suffix | Behavior |
| --- | --- |
| `GET /` | Paginate owned properties, or pass `organization_id` for an authorized organization. |
| `POST /` | Create a physical property. An optional `organization_id` selects the tenant; the server sets the creator and owner. |
| `GET /{property}` | Read an authorized property, including private location. |
| `PATCH /{property}` | Update physical fields. Omitted arrays are retained and provided arrays replace the full corresponding set. A type change requires replacement attributes when values are stored. |
| `DELETE /{property}` | Soft delete. Related records remain in storage. |
| `PUT /{property}/assignments/{membership}` | Assign an active employee with the scoped assigned-property permission. Repeating the request preserves the original assignment metadata. |
| `DELETE /{property}/assignments/{membership}` | Revoke the employee assignment. |

Organization admins and developer-role memberships need the scoped management permission and active membership in an active organization. Employees need the scoped assigned-property permission and an assignment for each property they read or update. They cannot create, delete or assign properties. The database enforces that a property and its assignment refer to the same organization. Public data is served separately by the legacy `/api/v1/properties` routes.

A write requires an active property type and validates its required attributes, numeric limits and active options. New properties use an active reference location. A legacy location may be retained when completing a migrated property. Each attribute is represented by `{"attribute_id": 123, "value": ...}`. Use JSON integers for integer values and option IDs, numbers or decimal strings for decimal values, JSON booleans for boolean values, strings for text and ISO dates, and nonempty lists of distinct option IDs for multi-select. Managed responses include the value's `data_type`. Decimal values are returned as strings. Cross-table composite foreign keys enforce type-to-attribute and attribute-to-option relationships independently of HTTP validation.

Private address and coordinates are optional. Send exact coordinates as a pair with up to six decimal places. Public location fields are server-controlled and rejected in management writes. Approximate visibility allows a center from an active, confirmed city or district. A confirmed district without a curated center can use its confirmed parent city's curated center. The pair is omitted when it equals the private coordinates. Existing manually entered public addresses and coordinates remain stored. Legacy title and description are withheld from public responses. Management responses use private, no-store caching.

## Phase 05 review

Management and public lists order by created_at descending, then UUID descending, with null timestamps last. The UUID makes ties deterministic. Offset pagination can still shift when records are inserted or removed between requests.

Organization property writes take the organization row lock before the property row lock, then authorize with current membership and assignment data. Organization creation of a property takes the organization lock before authorization. The membership management action uses the same organization lock when suspending members or changing their roles. This serializes writes within one organization. Direct changes to global role definitions, account state, or database rows outside this locking convention can still race with an in-flight request. Concurrent writes to the same field still use the last successful write.

## Approved business rules

- An assigned employee needs a direct organization membership permission named organization.properties.update-assigned-availability in addition to the existing assigned-property update permission. The canonical roles do not grant it by default. Run AuthorizationSeeder during rollout. Operators granting or revoking the permission should use the organization lock in the same transaction.
- Location centers are curated reference data. The migration leaves existing centers unset. Populate them only from approved city or district reference data.
- During the future listing migration, preserve legacy records and require moderation and verified currency before publication. Start the UTC 360-hour publication window after approval. Use the same publication, availability and expiry predicate in list and detail.
- Allow renewal requests after expiration, subject to eligibility and moderation. Listing publication and renewal implementation are future work.

## Database verification

PHPUnit defaults to SQLite in memory. PostgreSQL uses external DB_CONNECTION, DB_DATABASE and DB_URL values because phpunit.xml does not force its defaults. Use a disposable aqar_test_* database and explicitly set AQAR_DISPOSABLE_POSTGRES=1. Use a fresh disposable database for each migration upgrade test, since those tests assert intermediate schema states. The PostgreSQL concurrency test creates its own schema and uses separate property and membership connections. It verifies a lock timeout on the organization row, then commits the suspension and checks that the next write is denied.
