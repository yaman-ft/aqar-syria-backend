# Listings and publication

A property describes a physical asset. A listing is a separately moderated advertisement. Listing creation and retirement preserve the property UUID and dependent records.

## State transitions

| From | Action | To |
| --- | --- | --- |
| New | Advertiser creates | Draft |
| Draft | Advertiser submits | Pending review |
| Pending review | Website admin approves or rejects with a reason | Published or rejected |
| Rejected | Advertiser edits | Draft |
| Published | Deadline reached or website admin suspends | Expired or suspended |
| Expired | Advertiser requests renewal | Expired with one pending renewal record |
| Expired with pending renewal | Website admin approves | Published with a new 360-hour window |
| Expired with pending renewal | Website admin rejects | Expired |
| Non-closed listing | Advertiser archives or closes | Archived or closed |

Draft and rejected content can be edited. Published, pending, expired and suspended listings are frozen. Material changes to a live advertisement require a separate draft and moderation. Archiving the original advertisement removes its public representation. This preserves the original publication deadline and review record. Closing a listing leaves property availability in the property domain. An authorized transition to sold or rented closes submitted, published, expired or suspended listings of the matching purpose in the same transaction. Archived and closed listings cannot enter the renewal workflow. A later eligible offer uses a fresh moderated draft. Soft deletion hides the advertisement and retains histories. Retirement cancels any pending renewal.

Both personal and organization publication require an active verified creator, an active currency, and a live property with available status. Personal publication requires a canonical owner mapping. Organization publication additionally requires an active organization and an active creator membership in it. Managers create, close, archive, delete or assign listings within their own scope. Assigned active employees with the existing scoped update role can read, edit drafts, submit and request renewal in that organization. Listing assignment grants no authority to change physical availability. Website admin decisions require the platform gate. The moderation review must confirm the currency and check the title for private information. Public summaries omit free-text descriptions, contact fields and exact location. Coordinates come from the trusted Phase 05 center.

## Timing, locking and caches

Approval takes a UTC clock reading and adds 360 hours. Both public API families use the same visibility scope and require an expiry strictly after that reading. The deadline takes effect independently of scheduled writes. Public responses use no-store and ignore old conditional ETags. At deployment invalidate any edge rules or stored responses for the old public endpoints. Configure schedule:run every minute. The listings:expire command scans in chunks and rechecks status and the cutoff under a listing row lock before recording expiry. The scheduler can safely repeat the work.

Advertiser and moderation writes acquire organization, property and listing locks in that order where applicable. The renewal row is locked last. Policy and state checks happen inside the transaction. A competing write sees the committed state or waits. A unique partial index enforces one pending renewal per listing even outside the action. Approval rechecks advertiser, property and currency eligibility and also checks that the renewal requester retains access. Rejecting a renewal preserves the previous deadline. Both timestamps and historical decisions are retained on moderation and renewal records.

## Legacy cutover

Upgrade adds tables only. It leaves property data, IDs, descriptions, media and favorites in place. Old publication flags and old price and currency assumptions confer no public visibility. The UUID-based legacy list and detail now project the latest eligible linked advertisement, and preserve the physical UUID. When filtering the legacy list, the latest matching eligible advertisement supplies the price and purpose. Price bounds require an explicit currency. The new listing list uses listing IDs and listing detail uses slugs. Inventory and verify legacy currency and content before any import. Use draft, review and approve for each imported publication. No historical publication timestamp is inferred.

## Outstanding product decisions

Early renewal is currently unavailable. Confirm whether to offer it in a later release. The implementation uses available properties for both purposes, including renewal approval. Agree whether a rented property can be advertised for sale and whether simultaneous sale and rent or other overlapping advertisements should be exclusive. This phase adds no exclusivity rule. Confirm the desired workflow for editing a live listing in place, resuming a suspension, and any reminder schedule.

## ERD

~~~mermaid
erDiagram
    PROPERTIES ||--o{ LISTINGS : advertised_as
    USERS ||--o{ LISTINGS : creates
    ORGANIZATIONS o|--o{ LISTINGS : advertises
    CURRENCIES ||--o{ LISTINGS : prices
    LISTINGS ||--o{ LISTING_REVIEWS : reviewed_by
    LISTINGS ||--o{ LISTING_STATUS_HISTORY : transitions
    LISTINGS ||--o{ LISTING_PRICE_HISTORY : tracks_price
    LISTINGS ||--o{ LISTING_RENEWALS : renewals
    LISTINGS ||--o{ LISTING_ASSIGNMENTS : assignments
    ORGANIZATION_MEMBERS ||--o{ LISTING_ASSIGNMENTS : receives
    USERS ||--o{ LISTING_REVIEWS : reviews
    USERS ||--o{ LISTING_RENEWALS : requests
~~~

Organization listings reference the property and tenant together. Assignment foreign keys require the same tenant on both the listing and the membership. An assignment has an end timestamp and a partial unique index allows at most one active row per listing and member. Database constraints require positive prices, nonnegative deposits and valid publication timestamps with a reviewer. PostgreSQL also checks the exact 360-hour interval. Database tests run on in-memory SQLite and explicitly enabled disposable PostgreSQL databases. PostgreSQL concurrency tests use two independent writers and lock timeouts, then retry after the first writer commits to verify that state is rechecked. Upgrade tests use fresh databases to verify intermediate migration states.
