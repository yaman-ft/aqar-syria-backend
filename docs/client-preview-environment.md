# Client Preview Environment

This is a disposable Windows/Laragon development preview. It is not production deployment and it is not Phase 19.

## Startup

Prerequisites:

- Laragon PHP 8.5 and Node.js are available on `PATH`.
- A disposable PostgreSQL server is listening on `127.0.0.1:55483` (override with `PREVIEW_PG_PORT`).
- Mailpit is available on SMTP port `1025` for synthetic email capture.
- The machine has outbound HTTPS access to GitHub and Cloudflare.

From the backend repository:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\preview\start-preview.ps1
```

The script downloads `cloudflared` into the ignored `.preview` directory and verifies its SHA-256 checksum. It then creates/uses the isolated `aqar_preview_demo` database, runs additive migrations, seeds reference data and synthetic demo data, starts Laravel, Angular, the queue worker and the scheduler, and checks the public HTTPS URL before reporting success.

Override the frontend checkout when required:

```powershell
$env:AQAR_FRONTEND_ROOT = 'C:\Users\MSI\Desktop\aqar-syria-frontend-main'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\preview\start-preview.ps1
```

## Shutdown

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\preview\stop-preview.ps1
```

Shutdown targets only process IDs recorded in `.preview/state.json`, then removes that temporary state. It does not touch the normal `.env`, local application database, or source credentials.

## Access control and accounts

The tunnel URL is not authentication. A local Node gateway protects the Angular origin with temporary HTTP Basic Auth before Cloudflare receives the request. The generated access password and demo password are stored only in ignored `.preview/state.json`; they must be shared with the client out of band and never committed.

Synthetic application accounts use the `.test` domain:

- `seeker@example.test`
- `owner@example.test`
- `company.admin@example.test`
- `company.employee@example.test`

All four accounts receive the generated preview demo password. The company employee has an active membership, an assigned listing and the explicit assigned-contact permission. No Filament credentials are provided and `/admin` is not routed through Angular or the preview gateway.

## Routing and security

- Angular proxies `/api/**` and `/sanctum/**` to Laravel at `127.0.0.1:8000`.
- The browser sees one public HTTPS origin, so Sanctum session and XSRF cookies remain first-party.
- `APP_DEBUG=false`, `SESSION_HTTP_ONLY=true`, `SESSION_SECURE_COOKIE=true`, CSRF and Laravel authorization remain enabled.
- `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS`, `APP_URL` and `SPA_URL` are set from the generated public hostname at startup.
- Public map points use approved approximate Damascus reference coordinates; private coordinates and private storage are not exposed.
- Mail is directed to local Mailpit SMTP, never to unrelated real recipients.
- Private logs, `.env`, private storage and Filament are not exposed by the gateway.

## Services

The startup script runs:

```text
Laravel:    127.0.0.1:8000
Angular:    127.0.0.1:4200
Gateway:    127.0.0.1:4300
Queue:      php artisan queue:work marketplace --queue=marketplace --sleep=1 --tries=3 --timeout=60
Scheduler:  php artisan schedule:work
Tunnel:     cloudflared tunnel --url http://127.0.0.1:4300 --protocol http2 --no-autoupdate
```

Logs and process state are under ignored `.preview/`.

## Verification performed

The isolated PostgreSQL application was migrated and seeded successfully. Local integration checks passed for CSRF 419 behavior, CSRF-cookie 204, login/session persistence, logout 401, public listings, three approved map markers, listing detail, WebP media, personal owner workspace, company admin workspace, employee workspace/assignment, and persistent unread notifications for all relevant demo recipients. Frontend tests, build, lint and format checks also passed.

The mandatory external HTTPS acceptance was blocked in this environment: Cloudflare Quick Tunnel generated hostnames, but public DNS returned NXDOMAIN and the edge returned HTTP 530 Origin DNS error. The startup script therefore fails closed and stops services instead of reporting an unusable URL as a working preview.

Known limitations include the temporary/random tunnel URL, dependence on the local PostgreSQL cluster and Mailpit, no production email delivery, no public Filament access, and no production-readiness guarantee.
