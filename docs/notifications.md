# Marketplace notifications

The original UUID-based SmartAlert and AlertNotification tables are preserved. marketplace_notification_events is a transactional outbox. marketplace_notifications links a numeric account to an event with one row per recipient/event. Laravel's database worker delivers in-app rows and then sends a generic Laravel mail notification. The private API lists type, transition and read state. Example response item:

```json
{"id":12,"type":"contact","transition":"contacted","created_at":"2026-12-22 10:00:00","read_at":null}
```

| Event type | Transition | Current recipients |
|---|---|---|
| organization_application | approved, rejected | Active approved organization managers or the rejected applicant |
| listing | approved, rejected, suspended, expired | Current authorized personal or organization listing operators |
| listing_renewal | approved, rejected | Current authorized listing operators |
| listing_reminder | early, late | Current authorized operators of a publicly eligible listing in the same publication window |
| contact | created | Current authorized advertiser inbox members |
| contact | sent | Eligible seeker confirmation |
| contact | approved, rejected, revoked | Eligible sender |
| contact | approved_confirmed, rejected_confirmed, revoked_confirmed | Current authorized acting advertiser |
| contact | contacted, closed | Eligible sender |
| verification | verified, rejected, revoked | Eligible submitter with current subject access |
| report | resolved, dismissed | Eligible reporter |

Organization recipients are filtered by active account, active organization, current membership and applicable listing assignment or contact permission. Email delivery rechecks authorization. Stored notifications expose neither subject IDs nor sensitive data, and email links point to the authenticated notification inbox. Existing invitation mail stays on its current delivery path.

Contact submission writes two deduplicated outbox events: `created` for the authorized advertiser inbox and targeted `sent` for the seeker. Approval, rejection and revocation write a seeker event plus a recipient-targeted `*_confirmed` event for the acting authorized advertiser. Targeted events include the recipient account in the event key and are re-authorized before in-app or email delivery. The notification API exposes `contact_request_id`, `listing_id`, `listing_title` and `authorized_destination` only when the current viewer may still access the contact request; protected contact values are never included.

Run the scheduler every minute with php artisan schedule:run and supervise php artisan queue:work marketplace --queue=marketplace --timeout=60. The marketplace queue is a database connection on the same default database as the outbox and jobs table, with a 120-second visibility timeout. Queue claims and work insertion are atomic. Set the SMTP connection timeout below the job timeout in production. Both jobs have five attempts with increasing backoff. Email failure preserves the committed business action and in-app notification. Inspect php artisan queue:failed and retry a known failed job with php artisan queue:retry <id>. An operator should reconcile queued but unprocessed events if a job was manually discarded. A provider may accept email and time out, so a retry can send a duplicate.

Early and late windows default to 120 and 24 hours before expires_at. Configure LISTING_EARLY_REMINDER_HOURS and LISTING_LATE_REMINDER_HOURS. The scheduler records only the nearest applicable window. Delivery discards stale early reminders after entry into the late window, and checks current visibility and publication cycle before delivering either reminder. Event keys include listing ID, expires_at and the window. Renewal changes expires_at and creates a new cycle. Expiration uses the existing listings:expire command and writes the event during the actual status transition.

[API contract](openapi-notifications.json)
