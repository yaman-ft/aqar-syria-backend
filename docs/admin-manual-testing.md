# Administration smoke tests

Use a disposable local database. Enable intl, run migrations, seed AuthorizationSeeder, and provision a verified test account through authorization:grant-website-admin. Run php artisan filament:upgrade and php artisan serve --host=127.0.0.1. Open http://127.0.0.1:8000/admin in a fresh browser session.

1. Confirm guest redirection and sign in as the provisioned administrator. With ADMIN_REQUIRE_MFA=true, enroll a TOTP authenticator, sign out, then verify the next login requests a code. Test an SPA-only session and an account with the panel permission removed.
2. Open each review queue and apply one valid decision. Use a second tab to repeat a completed decision and confirm it is rejected. Compare listing approval and renewal expiration against the exact 360-hour rule.
3. Open an image snapshot preview and download a verification attachment. Confirm attachment and no-store headers. Repeat the direct download URL after losing reviewer permission.
4. Inspect the audit and System Health pages. Confirm sensitively scoped data stays off the dashboard and raw queue payloads are absent.
5. Switch ADMIN_LOCALE to ar and reload after clearing cached configuration. Verify right-to-left layout on desktop and a narrow viewport.
