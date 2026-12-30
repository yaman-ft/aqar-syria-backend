# Phase 03 reference data

## Legacy compatibility

The existing locations table remains the only location table. Its primary key and all property references remain UUIDs. The legacy governorate, city and district columns remain readable and keep their original values. They become nullable for new hierarchy records. An exact seeded legacy district tuple is linked in place using its current UUID. Rows without a confirmed mapping stay unclassified and continue to work with the legacy property API. The reference location API only reads classified hierarchy nodes.

The three legacy profile reference columns are unconstrained numeric placeholders. The migration renames them with a legacy_ prefix and creates nullable references under the original names. A residence uses the existing location UUID, while country and currency use bigint catalog IDs. Preserve unresolved values for a later explicit mapping. Numeric values do not establish a relationship to new seed IDs.

The seeder is explicit and preserves existing catalog edits on repeat runs. The forward geography import uses the pinned OpenSyria/OCHA release for 14 governorates, 62 districts, 272 subdistricts and released populated places. Existing canonical IDs, catalog edits and the linked legacy district are preserved. Populated places remain `locality` when the source does not provide a defensible city/town/village/neighborhood classification. Obtain client confirmation on labels, geographic coverage and catalog rules before production selection.

Before rollout, rehearse on an isolated copy, compare existing property UUID relationships and profile legacy values, and review unclassified locations and unresolved profile references. Use a forward migration to reconcile verified mappings. The reconciliation migration is forward-only because reversing a populated hierarchy or canonical profile references can lose data.

## Setup and API

```sh
php artisan migrate
php artisan db:seed --class=ReferenceDataSeeder
php artisan geography:import-reference
php artisan geography:import-reference --apply
```

The [OpenAPI document](openapi-reference-data.json) describes the six public endpoints and their JSON contracts. The location endpoint supports pagination and filters for country, immediate parent and level. Start a cascading selector with `?type=country`, then use `?parent_id=<uuid>` for each next level. Inactive locations, branches and countries are omitted. Legacy property filters retain their existing exact-location semantics.

The property-type attribute endpoint returns active, visible assignments with their required and filterable flags, numeric bounds, units, and active options for select types. Bounds are decimal strings, so clients can preserve precision. Type definitions support integer, decimal, boolean, text, date, single-select and multi-select. The initial catalog uses numeric, boolean and select definitions. Text and date definitions can also be configured. The initial required fields, limits and filtering choices are defaults for client review. This phase exposes metadata for form and filter rendering.

## ERD

```mermaid
erDiagram
    COUNTRIES ||--o{ LOCATIONS : contains
    LOCATIONS o|--o{ LOCATIONS : parent_of
    LOCATIONS ||--o{ PROPERTIES : legacy_location
    COUNTRIES o|--o{ USER_PROFILES : country
    LOCATIONS o|--o{ USER_PROFILES : residence
    CURRENCIES o|--o{ USER_PROFILES : preference
    PROPERTY_TYPES ||--o{ PROPERTY_TYPE_ATTRIBUTES : configures
    ATTRIBUTES ||--o{ PROPERTY_TYPE_ATTRIBUTES : applies_to
    ATTRIBUTES ||--o{ ATTRIBUTE_OPTIONS : defines

    COUNTRIES {
        bigint id PK
        string code UK
    }
    LOCATIONS {
        uuid id PK
        bigint country_id FK
        uuid parent_id FK
        string code UK
        string location_type
        string parent_location_type
        boolean requires_client_confirmation
    }
    PROPERTIES {
        uuid id PK
        uuid location_id FK
    }
    USER_PROFILES {
        bigint id PK
        bigint country_id FK
        uuid residence_location_id FK
        bigint preferred_currency_id FK
        bigint legacy_country_id
        bigint legacy_residence_location_id
        bigint legacy_preferred_currency_id
    }
    CURRENCIES {
        bigint id PK
        string code UK
        int decimal_places
    }
    PROPERTY_TYPES {
        bigint id PK
        string code UK
    }
    ATTRIBUTES {
        bigint id PK
        string code UK
        string data_type
        string unit
    }
    PROPERTY_TYPE_ATTRIBUTES {
        bigint property_type_id PK, FK
        bigint attribute_id PK, FK
        boolean is_required
        boolean is_visible
        boolean is_filterable
        decimal min_value
        decimal max_value
        int sort_order
    }
    ATTRIBUTE_OPTIONS {
        bigint id PK
        bigint attribute_id FK
        string code
        boolean requires_client_confirmation
    }
    AMENITIES {
        bigint id PK
        string code UK
        string category
    }
```

The location parent foreign key includes country and parent level. The level checks enforce country roots, governorates, districts, subdistricts and source-supported populated-place descendants while preserving the legacy city → district link. Each country can have one root. Legacy unclassified rows have nullable reference fields. Options are unique per attribute and pivot assignments are unique per type and attribute. Numeric bounds must be ordered.
