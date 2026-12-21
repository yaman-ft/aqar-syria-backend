# Seeker preferences and onboarding

A private profile belongs to one user through numeric users.id. UUID-based legacy alert records keep their existing relationships. Personal residence is independent of desired locations.

```mermaid
erDiagram
    users ||--o| user_profiles : has
    users ||--o{ property_preferences : owns
    property_types ||--o{ property_preferences : classifies
    currencies o|--o{ property_preferences : prices
    property_preferences ||--|{ preference_locations : targets
    locations ||--o{ preference_locations : identifies
    property_preferences ||--o{ preference_attributes : specifies
    attributes ||--o{ preference_attributes : defines
    preference_attributes ||--o{ preference_attribute_options : selects
    attribute_options ||--o{ preference_attribute_options : identifies
    property_preferences ||--o{ preference_amenities : requests
    amenities ||--o{ preference_amenities : identifies
```

## API and privacy

The [preferences OpenAPI](openapi-preferences.json) covers list, create, detail, update, delete and set-default under /api/v1/me/preferences. Use the established Sanctum cookie and XSRF flow. The active, email-verified user must hold the seeker role with marketplace.preferences.manage-own. Queries resolve identifiers through the authenticated user's relationship. A missing or foreign profile yields 404 to an eligible seeker. Notes and criteria are private. Successful private profile responses carry private, no-store caching.

Example POST body using illustrative catalog identifiers:

```json
{"purpose":"rent","property_type_id":1,"location_ids":["00000000-0000-4000-8000-000000000001"],"attributes":[{"attribute_id":2,"operator":"gte","value":2,"importance":"required"}]}
```

Example 201 for the first active profile:

```json
{"data":{"id":1,"name":"شقة للإيجار","purpose":"rent","property_type_id":1,"currency_id":null,"min_price":null,"max_price":null,"min_area":null,"max_area":null,"move_in_date":null,"notes":null,"is_active":true,"is_default":true,"location_ids":["00000000-0000-4000-8000-000000000001"],"attributes":[{"attribute_id":2,"operator":"gte","value":2,"importance":"required"}],"amenities":[]}}
```

## Validation and Angular forms

Choose a purpose, active property type and at least one distinct confirmed public-reference location. A missing name is generated. The reference seeder marks sample locations as requiring confirmation. Supply a reviewed location in a development fixture before testing onboarding. The residence selector uses the public location catalog and checks the final country/location combination.

Load the selected type's attribute definitions and active options. Show filterable attributes and their units and bounds. Property fact requirements do not require a seeker answer. Omission expresses no preference. Preserve false and zero when serializing.

| Type | Operators | JSON value |
|---|---|---|
| integer, decimal, date | eq, gte, lte, between | Scalar or inclusive object with min and max. Dates use YYYY-MM-DD. Decimals allow three fractional digits. |
| boolean, text | eq | Boolean or nonempty text |
| single_select | eq, in | Numeric option ID or nonempty unique ID list |
| multi_select | in | Nonempty unique ID list |

Options must belong to the attribute. Numeric endpoints must both obey type-specific bounds. Amenities and attributes accept importance, defaulting to preferred. Future Phase 09 matching can use required criteria as hard constraints, preferred criteria for ranking and optional criteria as additional interests. For option lists, in means any overlap. Unknown facts do not establish matches. Compare budgets in compatible currencies.

PATCH preserves omitted fields. Explicit null clears nullable scalars. Present collections replace the entire corresponding collection. Submit an empty attribute or amenity list to clear it. Locations must remain nonempty. Changing the type revalidates retained attributes. Send replacements in the same request if needed. Render 422 field errors, including indexed attribute paths. Currency is required whenever any price bound remains. Clear a maximum-only budget with `{"max_price":null,"currency_id":null}`.

## Defaults, transactions and completion

All profiles, including inactive profiles, count toward PREFERENCE_PROFILE_LIMIT (default 10). The first active profile becomes default. Changing default uses the dedicated idempotent POST operation. Deactivation or deletion selects the remaining active profile with the smallest ID. A user with only inactive profiles has no default.

Each mutation starts a transaction and locks the user's row before counting, loading current data or selecting a replacement. This serializes competing PostgreSQL writers even when a user has no profiles yet. Parent, child replacements, default and historical completion commit together. A partial unique index on the active default enforces the upper bound. SQLite uses its writer locking model. PostgreSQL tests exercise actual row contention on independent sessions.

Deleting a profile cascades to its children. Foreign keys preserve referenced catalog records. Composite keys reject duplicates. Numeric checks enforce nonnegative ordered budgets and areas. Typed columns, operand checks and composite option references protect attribute integrity. The action enforces current catalog eligibility and child cardinality.

First successful creation records historical completion, including an inactive profile. Deletion and deactivation preserve that timestamp. Current readiness requires an active, eligible profile. Profile PATCH accepts first and last name, country, residence, language (ar/en), currency, contact method (phone/whatsapp/email) and WhatsApp number through the active user's session. See [auth OpenAPI](openapi-auth.json).

## Manual acceptance

1. Sign in with a verified seeker and create two profiles. Inspect GET me, GET me/preferences and their cache headers.
2. Set the second profile as default twice and deactivate it. Verify the first becomes default. Delete the final active profile and inspect the historical onboarding timestamp.
3. Try changing type with an incompatible retained attribute. Expect 422. Repeat with replacement attributes.
4. Request a foreign profile as another eligible seeker. Expect 404. Change personal residence and verify the desired locations remain intact.

Phase 09 consumes active profiles through [personalized matching](property-matching.md).
