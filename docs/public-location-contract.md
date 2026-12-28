# Public listing location

Save the selected catalog `location_id` and explicitly select `location_visibility: "approximate"` to request public location display. Exact coordinates may be sent together as `private_latitude` and `private_longitude`. The current approved contract derives the public pair from curated reference data. Property management writes reject public coordinates and public addresses. Preview the location using the server-generated public pair.

A confirmed active city or district with a curated center supplies the point. A confirmed active district without a curated center can use its confirmed active parent city center. An existing district center takes precedence, including when it lies outside the requested bounding box. Private visibility, missing approved reference data and a public point indistinguishable from the private point suppress both public fields.

Example request `GET /api/v1/listings/map?north=34&south=33&east=37&west=36`. Coordinates in the response are decimal strings, for example `"public_latitude": "33.51", "public_longitude": "36.29"`. Use longitude for the east/west bounds and latitude for the north/south bounds. An eligible listing's map marker and `GET /api/v1/listings/{slug}` use the same public point. The map retains its result limit and truncation metadata. Properties remain subject to the canonical listing eligibility scope.
