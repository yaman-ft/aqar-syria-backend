# Contact approval checkpoint

The existing [Contact Requests OpenAPI](openapi-contact-requests.json) is authoritative. The current create endpoint accepts `contact_method: "email"` and requires explicit `share_contact: true`, which stores the seeker's email snapshot. Advertiser CRM status and its history currently use `new`, `contacted` and `closed`.

Consent-based recipient disclosure, WhatsApp access and revocation are pending. Historical CRM states are not evidence of recipient consent. The frontend must not present an approval button or a WhatsApp action as an available API capability at this checkpoint.

Existing unread count is `GET /api/v1/me/notifications/unread-count`. The shape is `{"data":{"unread_count":2}}` for a synthetic account with two unread records. The query counts all owned unread records independently of notification pagination. Run `php artisan schedule:run` once per minute and supervise `php artisan queue:work marketplace --queue=marketplace --timeout=60`. See [Notifications](notifications.md) for read operations and outbox recovery.

The existing database constrains `contact_method` to email, requires an encrypted seeker snapshot and a consent timestamp, and enforces a partial unique index on open CRM states. A forward migration for the consent flow needs to address these constraints together. Preserve the existing rows and their CRM history as legacy, make the new seeker's disclosure optional, and enforce uniqueness for pending approval independently from the CRM state. The existing assigned-employee CRM permission is not evidence that an employee may disclose the organization's number. The new decision path needs its own capability and must use the organization's selected contact channel for an organization-owned listing.
