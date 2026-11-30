# AqarSyriaNL Project Audit

## Current structure

This repository is a Laravel 13.43 application using PHP 8.5.12, PHPUnit 12.5.45, Vite, and Tailwind. It contains a Laravel-rendered frontend skeleton, not an Angular application. Git is not initialized in the inspected directory.

Backend code is organized as a conventional Laravel application with models, one property controller, API/web routes, SQLite development data, seeders, factories, and feature tests.

## Audit findings

- Before this phase there were no authentication endpoints, Sanctum flow, email verification, password reset, Form Requests, API Resources, Spatie permissions, or organization memberships.
- The existing domain schema is legacy UUID-based and combines property and listing concerns. It also has a custom UUID roles table.
- The local .env points to a non-existent SQLite path/name; no development database was created or reset.
- No Angular project was present in this workspace; only the Laravel Vite/Tailwind skeleton exists.
- Git is not initialized in the inspected directory.

## Foundation implemented

- Additive user authentication columns, status, timestamps, and soft deletes.
- user_profiles table and model.
- Sanctum stateful API middleware and secure session-based registration, login, logout, and current-user endpoints.
- Spatie Permission with isolated permission_roles and pivot tables, preserving the legacy roles table.
- organizations and organization_members foundation tables.
- Signed email verification, generic password reset responses, status validation, and auth/password-reset rate limits.
- Public registration limited to seeker and owner.
- Feature tests for registration, roles, login/session, logout, suspended accounts, and privilege rejection.

## Required packages

- laravel/sanctum
- spatie/laravel-permission

Both are installed in composer.json and composer.lock.

## 15-day lifecycle migration plan

The dedicated lifecycle phase should add listings as a separate table and preserve existing property records. It should include publication_status, published_at, expires_at, expired_at, review/status history, renewals, and concurrency-safe indexes. Public queries must require publication_status = published and expires_at > now() in the query itself. Approval and renewal should calculate exactly published_at + 360 hours in UTC inside a transaction with a row lock. Scheduler expiry is only an optimization; it must be idempotent and never be the sole visibility rule.

## Proposed implementation order

1. Complete foundation hardening: CORS/stateful domains, verified-email middleware, authorization policies, and organization invitation boundaries.
2. Reference data and dynamic property attributes.
3. Separate properties/listings, moderation, media privacy, and the 15-day lifecycle.
4. Seeker preferences, search, favorites, and contact requests.
5. Organization invitations, scoped roles, assignments, and developer account basics.
6. Filament moderation, verification, reports, and API documentation.
7. Integration/security review, deployment checklist, and client acceptance.

## Remaining risks

- Legacy UUID relationships require a deliberate compatibility migration before reconciliation with the target bigint-only schema.
- Production CORS, HTTPS, cookie domain, and Angular XSRF values still require deployment configuration.
- Email delivery is currently configured with the log mailer in .env.example.
- Organization-scoped Spatie teams/permissions are not enabled yet; memberships are foundation only.
- Admin MFA is not configured.
