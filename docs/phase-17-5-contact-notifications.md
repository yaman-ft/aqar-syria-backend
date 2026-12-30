# Phase 17.5 — Contact request notifications and frontend action feedback

## Scope

This phase completes the focused contact-request notification and action-feedback flow. It reuses the existing marketplace notification outbox, database queue, Angular `NotificationCount` service and shared feedback viewport. No realtime provider, second queue or WhatsApp delivery integration was added.

## Backend behavior

- Submission keeps the contact request pending and writes two idempotent outbox events: `contact.created` for the authorized advertiser recipients and targeted `contact.sent` for the seeker.
- Approval, rejection and revocation keep the existing locked state transition and write the affected-seeker event plus a targeted `contact.approved_confirmed`, `contact.rejected_confirmed` or `contact.revoked_confirmed` event for the acting advertiser.
- Targeted event keys include the recipient user ID. `marketplace_notifications` keeps the existing unique `(user_id, event_id)` constraint, so retries do not duplicate persistent notifications.
- Organization recipient resolution still requires active membership, organization scope, listing assignment and the existing contact-request permission. Delivery rechecks authorization before both in-app and email delivery.
- Notification API records expose safe `contact_request_id`, `listing_id`, public `listing_title` when available, and `authorized_destination`. They never expose email, WhatsApp numbers, raw snapshots, invitation tokens or private payloads.
- Existing `GET /api/v1/me/notifications`, unread-count, read and read-all endpoints remain the API surface. No incompatible endpoint was added.

## Frontend behavior

- `NotificationCount` polls the authoritative unread-count endpoint and the first notification page every 45 seconds, on navigation/focus/visibility and explicit mutation refresh.
- Polling uses `exhaustMap`, so requests do not overlap; it is disabled for guests, paused while hidden, and naturally recreated on logout/account or organization-context changes.
- The first response establishes an in-memory high-water mark, so old unread notifications do not replay as toasts after login or reload. New incoming contact events show one localized informational toast keyed by the notification ID.
- Seeker contact submission and advertiser decisions show immediate success feedback only after a successful response. Failures use the shared error feedback service and authoritative state is refreshed after conflicts.
- Contact collections refresh after submission and incoming contact decisions. The shared navbar bell displays the backend count, caps the visible badge at `99+`, and now contains a compact notification dropdown.
- Notification links use the backend authorization destination and contact identifier. If access is no longer available, the UI falls back to the existing unavailable/resource-safe behavior.

## Queue and operational requirements

Continue running:

```text
php artisan schedule:run
php artisan queue:work marketplace --queue=marketplace --timeout=60
```

The scheduler enqueues committed outbox rows. The marketplace database queue remains retryable with the existing five-attempt jobs and backoff. Email failure leaves the committed contact request and in-app notification intact.

## Known limitations

- Delivery is scheduler/queue based rather than WebSocket based; observed UI latency is bounded by the polling interval plus queue latency.
- The mandatory two-session authenticated browser scenarios require verified fixture accounts, a running worker and a disposable PostgreSQL environment; they must be recorded during release acceptance.
- Notification email text remains generic and contains no protected contact data; detailed localized copy is provided in the Angular in-app feedback and notification UI.
