# Phase 16.2 Filament modernization

Starting branch `foundation-auth-updates`, revision `74740450d5075d49340ef39a8a8ce76da8c14f7f`. Laravel 13.43.0, PHP 8.5.13 and Filament 5.12.7 were inspected locally.

## Defect register

| Affected area | Observed baseline and cause | Expected outcome and change | Regression evidence |
| --- | --- | --- | --- |
| Resource tables | Shared row actions used the default button or modal trigger presentation | Native icon buttons, accessible labels and localized tooltips | AdminPanelTest asserts rendered icon action and row URL |
| Resource detail | Most resources registered only an index route. Verification kept a dedicated view | Authorized detail pages share table action definitions | AdminPanelTest checks user detail suspend/activate lifecycle |
| Arabic panel | General labels came from English keys, and metadata fell through to identifiers. Some references read English directly | Translate shared labels and states, choose localized catalog names | Arabic property detail test and browser screenshots |
| Property specifications | The infolist encoded type, identifier and raw value as text | Typed values and localized labels ordered by the property type pivot | AdminPanelTest renders false, zero, option label and ordering |
| Admin session | Effective database sessions had a sliding 120-minute lifetime, no browser-close expiry and no cached configuration. A panel binding had no fixed timestamps. The inherited login offered remember me | Dedicated deadlines, warning and fresh sign-in | Controlled time and HTTP Livewire tests in AdminPanelTest |
| Dashboard | Global periods and charts already existed. Several KPIs linked to unfiltered lists and only verification had a focused queue | Filtered KPI links, all supported moderation queues, recent trust activity and explicit refresh | VerificationDashboardTest and browser review |

There are no schema migrations, marketplace REST route changes, role grants or listing lifecycle changes in this phase. New URLs use existing Filament resource prefixes plus `/{record}`. Platform API session gating retains its existing 403 contract and now requires an unexpired binding.

See the [panel architecture](admin-panel-architecture.md) and [admin session policy](admin-session-security.md).

## Verification evidence

- Full PostgreSQL run on the verified disposable database `aqar_test_phase162`, using PostgreSQL 19.0, passed all 152 tests with 1,592 assertions. The full in-memory SQLite run passed 145 tests with 1,546 assertions and skipped seven PostgreSQL-specific tests. Both full runs preceded the final presentation adjustments.
- Chrome and Playwright used disposable SQLite fixtures. Arabic and English login, record navigation, dashboard date selection, canvas rendering, filtered listing KPI navigation, moderation display, table tooltips, listing approval, verification rejection, typed property specifications, and expiry during a real Livewire request were exercised. The dashboard was checked at 390, 768, 1024, 1440 and 1920 pixels in RTL and LTR. Screenshots are under `storage/app/private/phase-16-2-review/`.
- The isolated catalog had one location missing an Arabic label. Other reviewed catalog tables had no empty Arabic labels in the fixtures. Catalog data in deployed databases was outside this audit.
- Composer audit returned exit 1 with 58 advisories across 13 locked packages. The affected packages were Laravel, Guzzle, Eloquent Power Joins, CommonMark, Carbon, OpenSpout, Symfony Error Handler, HttpFoundation, HttpKernel, Mailer, Mime and Routing, and phpdotenv. Twelve were reported high severity. The lockfile was unchanged.
- Remaining visual acceptance includes a complete locale and accessibility inventory, every responsive detail or modal combination, and verifying chart tooltip values and legend interactions. The recent activity widget covers the existing trust events for verification and reports. Listing, organization, renewal and account events remain in their existing histories.
