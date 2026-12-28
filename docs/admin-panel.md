# Platform administration

See the [current panel architecture](admin-panel-architecture.md) and [session policy](admin-session-security.md) for the Phase 16.2 changes.

The platform panel is at /admin and uses Filament 5.12.7 and Livewire 4.4.13 on the web guard. Enable PHP intl alongside the existing extensions. The built-in Filament assets are sufficient for this panel. Run composer install followed by php artisan filament:upgrade to publish the versioned assets after deployment. Existing Vite entry points serve the original application.

Apply the panel migration and run php artisan db:seed --class=AuthorizationSeeder. Provision an existing active, email-verified account using php artisan authorization:grant-website-admin <user-id> --confirm-email=<email>. Admins sign in at /admin/login. Enroll a TOTP authenticator when prompted by the panel. Production requires MFA and the panel requires a dedicated login even when the browser already has an SPA session. Set ADMIN_REQUIRE_MFA=true to exercise required enrollment locally. The panel defaults to Arabic and Filament RTL. Set ADMIN_LOCALE=en for an English panel. Domain labels use English translation keys.

Use the dashboard for pending verification, current marketplace totals and bounded period analytics. Use System Health for backlog and configured schedule. Worker and scheduler liveness require external operational monitoring. The existing marketplace worker and schedule:run remain responsible for the delivery jobs described in [Notifications](notifications.md). See [Phase 15.1](phase-15-1-backend.md) for dashboard definitions and the frontend contract.

The panel uses existing domain actions for listing moderation and renewal, organization application review, verification and report decisions. Media previews load the submitted listing snapshot through protected delivery. Verification links download private attachments through the existing authorization and storage implementation. Contact messages, private seeker preferences and advertiser notes are out of scope for platform inspection.

Organization activation and suspension have no panel mutation. Properties are inspected read-only. Catalog labels are editable and countries, property types and amenities support creation. Identifier, hierarchy, currency scale, attribute type and type-to-attribute constraints are read-only to protect existing facts and preferences. Physical property type definitions appear within the property type detail. Catalog actions record actor and record key. Account suspension and activation use audited actions and refuse website administrator targets.

Administrative REST endpoints require a current Filament session. The marketplace SPA cannot establish that context. Before production, enable HTTPS and secure cookies, verify correct proxy and session configuration, enroll each administrator in MFA, supervise the schedule and worker, and fulfill the document storage requirements in [Verification](verification.md). See [Phase 14.5 authorization](phase-14-5-authorization.md).

[Filament installation](https://filamentphp.com/docs/5.x/introduction/installation) ? [Filament MFA](https://filamentphp.com/docs/5.x/users/multi-factor-authentication)

The Phase 12 lock audit reported 53 advisories in 11 pre-existing packages, including 10 high-severity entries. The resolved versions of all pre-existing packages are unchanged. Resolve and re-audit the affected baseline dependencies before production rollout.
