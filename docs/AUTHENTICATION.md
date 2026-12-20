# Angular SPA authentication

The v1 authentication API uses Laravel's `web` session guard. Angular sends the session cookie with requests. The API does not issue bearer tokens.

## Local development

Use `http://localhost:4200` for Angular and `http://localhost:8000` for Laravel. Keep the hostname consistent across the browser and backend. Configure the backend with the auth settings in [the local environment example](../.env.example). Run a local SMTP capture service such as Mailpit on port 1025 for verification and reset messages.

Prefer an Angular development proxy that forwards both `/api` and `/sanctum` to Laravel. Make Angular requests with relative URLs, and preserve the frontend Origin or Referer through the proxy. Enable Angular's standard XSRF support, which reads the `XSRF-TOKEN` cookie and sets the `X-XSRF-TOKEN` header on eligible mutating requests. Call `GET /sanctum/csrf-cookie` before the first auth POST and use the latest cookie after login or logout. Use `Accept: application/json` throughout.

For direct requests to the backend origin, enable credentials on every Angular request including the CSRF bootstrap. Angular's default interceptor skips absolute cross-origin URLs. For this setup, add a frontend interceptor that copies the decoded `XSRF-TOKEN` cookie into `X-XSRF-TOKEN` on mutating requests only to the explicitly configured backend origin and API prefix. Keep the frontend and backend same-site. CORS requires full origins including scheme and port, while Sanctum's stateful allowlist uses host and port. Requests need a recognized `Origin` or `Referer`.

## Production

Use the [production environment example](../.env.production.example) and serve the SPA, `/api`, and `/sanctum` over the same public HTTPS origin through the reverse proxy. Leave `SESSION_DOMAIN=null` for host-only cookies. If deploying on separate trusted sibling subdomains, configure the parent domain for the cookies, allowlist the Angular origin explicitly, and verify the credentialed cross-origin flow in a browser. A parent-domain cookie is sent to its sibling hosts, so use that setting only where the domain is controlled.

Laravel enforces Secure session cookies in production and HttpOnly session cookies in every environment. Sanctum uses SameSite=Lax for SPA sessions. The XSRF cookie is intentionally readable by JavaScript. Use database sessions on the primary database for revocation, shared rate-limit storage across replicas, and an actual mail transport. Configure the reverse proxy's host, HTTPS and trusted forwarding headers so signed verification URLs match their public address. Keep mail bodies, reset query strings, signed links and request payloads out of application, proxy and analytics logs. Refresh the Laravel configuration cache after environment changes.

## Endpoint flow

| Request | Result |
| --- | --- |
| `GET /sanctum/csrf-cookie` | Initializes the session and XSRF cookies. |
| `POST /api/v1/register` | Creates a seeker or owner with a profile and sends verification after commit. Returns 201. Sign in separately. |
| `POST /api/v1/login` | Accepts email, password and optional boolean `remember_me` defaulting to false. Rotates the session and CSRF token. |
| `GET /api/v1/me` | Returns the active session's user, including email verification state. |
| `POST /api/v1/logout` | Invalidates the session and rotates the CSRF token. |
| `GET /api/v1/email/verify/{id}/{hash}` | Expiring signed link for an active account. Opens independently of the SPA session. |
| `POST /api/v1/email/verification-notification` | Rate-limited resend for a signed-in, active account. Already verified accounts receive the same acknowledgement. |
| `POST /api/v1/forgot-password` | Returns a generic acknowledgement. The broker sends eligible accounts a link to `SPA_URL/reset-password`. |
| `POST /api/v1/reset-password` | Accepts email, token, password and password confirmation. Consumes the broker token, rotates remember credentials and revokes stored sessions and legacy API tokens. The SPA should discard its user state and sign in again. |

Have Angular read the reset query parameters, remove them from the browser URL with history replacement, and submit them in the JSON body. Render error and retry states for 401, 403, 419, 422 and 429. On 419, obtain a fresh CSRF cookie before letting the user retry. Protected marketplace routes should use `marketplace.auth` and their authorization policy. Account recovery routes and `/me` remain usable before verification. The existing public property reads retain their public contract.

## Legacy compatibility and deployment review

The user resource retains legacy registration labels in `roles` and includes `authorization_roles` for canonical user roles. See the [permission matrix](PERMISSION_MATRIX.md) for role scope, safe migration, and provisioning.

This phase uses the existing soft-delete column, unique email constraint, numeric authentication key, and UUID references. Registering writes canonical emails, and validation checks existing addresses including soft-deleted accounts. Login and recovery resolve a single case-insensitive legacy address while passing the stored address unchanged to the password broker. If legacy records normalize to the same address, review and resolve the conflicting accounts through a verified support process. No account backfill or table migration is required. Keep other email writers aligned with the same normalization rule.

Before release, verify proxy forwarding and cookies over HTTPS, mail delivery and link destinations, and password reset on two signed-in browser sessions. Review the separate PostgreSQL deployment and existing data before production rollout.

## HTTP CSRF verification

Run the following from the backend root with PHP 8.5 and SQLite enabled. The script starts a local HTTP server with a disposable SQLite database and a non-testing Laravel environment, checks allowed and untrusted CORS preflights, inspects cookie behavior, and exercises registration, login, current user, and logout through live HTTP. It expects a 419 for missing or invalid CSRF and a 200 or 201 on the matched token path. The server must be able to bind the selected local port.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/Integration/auth-http.ps1 -Php php -Port 18085
```

Run the PHPUnit suite separately with its isolated SQLite configuration. Laravel bypasses CSRF in PHPUnit feature requests. For a real Angular browser check, open DevTools with the configured SPA running, confirm the CSRF bootstrap sets both cookies, inspect `X-XSRF-TOKEN` on a login request, and confirm HTTPS/HttpOnly/SameSite attributes in the browser's cookie panel.


PATCH /api/v1/me updates allowlisted personal fields under spa.auth. Verified seekers manage private profiles under marketplace.auth. See [preferences and onboarding](seeker-preferences.md).
