# Public listing search

GET /api/v1/listings uses ListingSearch and the canonical publiclyVisible scope. SearchListingsRequest validates query parameters before SQL execution. The title keyword is a literal case-insensitive substring on the moderated listing title. Fields from legacy descriptions, addresses and contacts are excluded.

Use purpose, property_type_id, country_id, currency_id, min_price, max_price, min_area, max_area, rental_period and availability_status (available). Price comparison and ordering require purpose and currency. Rent also requires the exact stored period. There is no conversion. Area uses total_area. Location selections (location_id or repeated location_ids[]) include active public descendants through the existing country/governorate/city/district hierarchy. Selections use OR; filter categories use AND. All amenity_ids[] must be present.

Send attributes as a URL-encoded JSON array (8192 bytes and 12 criteria maximum). Example before encoding: [{"attribute_id":4,"operator":"between","value":{"min":2,"max":4}}]. Select the matching property type. Integer, decimal and date support eq/gte/lte/between. Boolean and text support eq. Single-select supports eq/in and multi-select supports in (any overlap). Options must be active and owned by the definition. Definitions must be visible and filterable. A missing fact never satisfies a condition.

Example: GET /api/v1/listings?purpose=sale&currency_id=1&max_price=100000&sort=price_asc. Use real catalog identifiers. Angular should follow the returned links.next, preserve JSON scalar types and render field errors from 422 responses. Sorting accepts newest, oldest, price_asc, price_desc, area_asc and area_desc. Unknown areas come last. Publication time and listing ID break ties. Page size defaults to 20, maximum 50.

GET /api/v1/listings/map?north=34&south=33&east=37&west=36 accepts the same filters and sort, with limit instead of pagination (100 by default, maximum 200). Bounds are inclusive and must have positive width and height; split antimeridian boxes client-side. Markers contain listing ID, slug, purpose, price, currency, period, type and approximate coordinates. Read meta.truncated before treating markers as complete. Only the trusted reference center can supply coordinates. Private mode, absent centers and a center equal to the exact private point are excluded.

## PostgreSQL measurement

The additive migration creates partial published, nondeleted indexes for publication-time ordering and purpose/currency/price. Attribute and amenity predicates use existing property-first keys. On 2000 synthetic listings across 100 properties, EXPLAIN ANALYZE for a narrow budget returned 13 rows in 0.958 ms with 84 shared-buffer hits and used listings_public_budget. A ranked page with one preferred amenity returned 21 rows including the pagination sentinel in 105.046 ms with 98 shared hits. Fetching the ranked page and its related data took 13 queries. These are isolated execution times, not end-to-end latency. The PHP retained-memory delta was affected by reclamation and does not establish peak memory. Larger catalogs, concurrent load and many preferred criteria remain unmeasured.

See [search OpenAPI](openapi-search.json) and [matching](property-matching.md).
