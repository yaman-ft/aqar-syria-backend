# API inventory — Phase 00

This is the Phase 00 snapshot. See the [authentication](openapi-auth.json), [reference data](openapi-reference-data.json), and [organization](openapi-organizations.json) OpenAPI contracts for current routes added or updated since this audit.

`php artisan route:list -vv` returned 14 routes in the isolated test environment. Laravel lists HEAD alongside GET.

| Method | Path | Handler and current contract |
| --- | --- | --- |
| GET | `/` | Web welcome view. |
| GET | `/up` | Laravel health route. |
| GET | `/sanctum/csrf-cookie` | Sanctum web route. Initializes the SPA CSRF flow. |
| POST | `/api/v1/register` | `AuthController::register`. Names, email, optional phone, confirmed password and seeker/owner account type. Returns 201 and prompts email verification. |
| POST | `/api/v1/login` | `AuthController::login`, explicit web middleware. Email/password. Returns user and session on success, 422 for incorrect credentials and 403 for inactive account. |
| POST | `/api/v1/logout` | `AuthController::logout`, web and `auth:web`. Invalidates session and regenerates CSRF token. |
| GET | `/api/v1/me` | `AuthController::me`, web and `auth:web`. Returns own profile and roles. No update method. |
| POST | `/api/v1/forgot-password` | `AuthController::forgotPassword`. Email through password broker and generic message on normal return. Reset URL configuration is missing. |
| POST | `/api/v1/reset-password` | `AuthController::resetPassword`. Email, token, confirmed password. Invalid/expired token returns 422. |
| GET | `/api/v1/email/verify/{id}/{hash}` | `AuthController::verify`, named `verification.verify` with signed middleware. Numeric user ID and email hash. Updates verification and emits event. |
| GET | `/api/v1/properties` | `PropertyController::index`. Public published/featured rows, UUID-descending pagination and a 30-second application cache. |
| GET | `/api/v1/properties/{id}` | `PropertyController::show`. UUID-only route. Public published/featured rows, or 404. Uses an updated-at cache key after checking status. |
| GET | `/storage/{path}` | Framework local temporary download route. Review disk serving and signed URL settings before private documents are added. |
| PUT | `/storage/{path}` | Framework local temporary upload route. No application verification document contract exists. |

## Middleware and response details

- Bootstrap applies Sanctum's stateful frontend middleware to v1 routes and JSON exception rendering to API requests. v1 is throttled at 60/minute, with auth limited to 5/minute and reset to 3/minute by normalized email and IP. Browser credential, CSRF, trusted origins and cookie behavior require end-to-end verification.
- Property list accepts `page` (1–10000), `per_page` (1–30, default 12), `type` (sale/rent), UUID `location_id`, and nonnegative `min_price`/`max_price`. It returns `data` and `meta.page`/`meta.has_more`. The detail includes legacy description, location JSON and AI estimate. Both return ETag and support conditional revalidation. Both lack a real publication window.
- Auth uses four Form Requests and user/profile Resources. The property controller validates and shapes the list/detail reads directly. Preserve the existing route and response contract during migration wherever it is compatible with privacy and visibility rules.

## Contract gaps

No OpenAPI artifact was found in the application tree. Version an OpenAPI document during implementation and reconcile current v1 auth paths with the proposed contract before moving or aliasing endpoints. Missing application routes include verification resend, profile update, reference data, listings, advertiser writes/media, moderation and renewals, seeker preferences/favorites/contact/reports, organization membership/invitations/assignments, and verification documents. Recommendations and other future modules remain outside P0.

Phase 08 adds PATCH /api/v1/me and six [private preference operations](openapi-preferences.json).
