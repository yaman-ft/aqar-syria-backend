# Favorites and contact requests

All endpoints are session-based and require an active verified account. Successful responses use private, no-store. Reapply AuthorizationSeeder after migration to provision the seeker permissions marketplace.favorites.manage-own and marketplace.contact-requests.send. An assigned employee needs a direct organization membership grant of organization.contact-requests.manage-assigned under the web guard, alongside the existing assigned-listing role permission. The employee role has no default grant for contact data.

## Favorites

GET /api/v1/me/favorites returns the seeker's saves ordered by descending favorite ID. PUT /api/v1/me/favorites/{listing} saves a currently public numeric listing ID and returns 200. Repeating PUT while it is public returns the same saved row and timestamp. DELETE at the same path returns 204 even when the save is already absent or the listing is no longer public. List requests accept page and per_page (20 by default, maximum 50).

When the listing is hidden or expired, its save remains. Example list item:

```json
{"id":7,"listing_id":42,"saved_at":"2026-12-21T10:00:00.000000Z","available":false,"listing":null}
```

The numeric listing ID lets the seeker remove a hidden favorite. A listing that becomes public supplies its current public resource and approved media. The unique user/listing pair prevents duplicate saves. The historical favorites table connects users.uuid to properties.id. Retain those records and endpoints. An eventual migration needs an approved, deterministic mapping from each saved physical property to a listing or a product decision to carry both save types forward.

## Contact and advertiser follow-up

POST /api/v1/me/contact-requests accepts this body:

```json
{"listing_id":42,"message":"I would like to discuss this listing.","contact_method":"email","share_contact":true}
```

Only verified account email is supported. The requester explicitly consents to sharing this value with the recipient. The server snapshots and encrypts the email and records the consent time. Do not send a recipient ID or contact address. The listing must be currently public. A seeker cannot contact a listing they own, created or can manage. Sent list and detail expose the message, contact method, status and timestamps. They omit advertiser notes and the email snapshot.

Contact requests double as leads. Each row points to the listing and seeker and records the personal advertiser or organization resolved at creation. The source listing and related history are retained through expiration, soft deletion and archival. The original personal advertiser retains access while eligible. Company and developer managers require a current active membership in the original active organization. Employees also require a live listing assignment and a direct permission grant on their own active membership. Membership suspension, organization suspension, assignment removal and a deleted listing remove employee access. The listing creator has no separate organization authorization. Out-of-scope detail and writes return 404.

Advertiser lists filter by status, listing_id and organization_id within the caller's authorized scope. The paginated list omits the email snapshot and notes. Detail returns shared_contact, notes and status_changes. For example PATCH /api/v1/advertiser/contact-requests/7/status with {"status":"contacted"} returns data.status equal to contacted and an audit row with actor_id and created_at. Valid transitions are new to contacted or closed, and contacted to closed. Closed is terminal. POST to the notes endpoint appends an internal note of up to 1000 characters. Each lead allows up to 50 notes.

A partial unique index admits one open request per seeker/listing pair. A duplicate returns 409. Closing a request allows a new one, with optional CONTACT_REQUEST_REOPEN_DELAY_SECONDS (default 0). The named limiter counts attempts per account using CONTACT_REQUESTS_PER_MINUTE (default 3) and CONTACT_REQUESTS_PER_DAY (default 15). New requests and advertiser writes take locks in organization, property, listing and then actor order. The initial audit row commits with the contact request. Later state changes commit with their own history row.

## Phase 11 integration

ManageContactRequest::create and ManageContactRequest::changeStatus are the planned sources for ContactRequestCreated and ContactRequestStatusChanged. A future event or outbox payload should contain the contact request ID and transition metadata. Dispatch after commit and resolve current recipients at delivery time. Keep private message text and email snapshots out of event payloads and logs.

[Favorite API](openapi-favorites.json) · [Contact request API](openapi-contact-requests.json)

## Seeker workspace lookups

GET /api/v1/me/favorites/status accepts 1–50 distinct positive listing identifiers in repeated listing_ids[] parameters. The existing private seeker guard scopes the response to the caller. The data envelope contains saved_listing_ids only, including historical favorites. Fetch public listing information through the existing visibility-controlled endpoints.

Sent requests include a public listing summary that becomes null when its listing loses public eligibility. The detail projection also includes status transitions and timestamps. The sender scope remains enforced for both reads. Actor identities, shared contact values and advertiser notes stay private.
