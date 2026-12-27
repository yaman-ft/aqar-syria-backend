# Personal owner read API

Phase 16 adds an owner-scoped read API under `/api/v1/advertiser/personal`. See [OpenAPI](openapi-personal-owner.json). All routes use verified marketplace sessions and the personal property permission.

The aggregate returns database counts and up to five recent and five attention listings. The public count reuses the canonical public eligibility query. The expired count includes stored expired listings and published listings whose deadline has passed. The distribution is grouped by recorded state and can differ from effective expiry.

The property list returns summaries with an authorized cover identifier, catalog location and latest verification state. The property detail also returns the existing managed fields, typed location ancestors and the canonical approximate center when eligible. Legacy properties with untyped locations omit the catalog location.

The listing filter for `published` follows public eligibility. The `expired` filter includes stale published listings at the effective boundary. A listing record exposes the latest review and renewal state and its reviewed cover ID. The owner detail returns reviewed image metadata under the same personal authorization. The public thumbnail endpoint continues to enforce publication eligibility.

The renewal and contact collections paginate and filter independently. Contacts retain recipient-policy access after listing retirement. Only the contact detail loads shared contact information, notes and status changes. Renewal history remains available on the existing per-listing endpoint.

The property verification detail authorizes the personal property, then selects the latest receipt submitted by the current user for that subject. Files remain on the existing independent download path and are reauthorized by the verification action. Public location fields come from the original publication privacy rules.

No schema migration is required. Deploy Laravel before Angular. Keep `/api/v1/advertiser/**` on the Laravel origin and do not cache private responses.

