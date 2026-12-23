# Permission matrix

Spatie Laravel Permission stores role assignments and permission grants under the `web` guard. Laravel policies and explicitly registered gates enforce those grants in context. Role names use lowercase snake case. Permission names use lowercase `scope.resource.action`, with hyphens inside actions such as `update-own`. Add permissions to the enum and seeder as part of the change that consumes them.

| Canonical role | Assigned to | Permissions |
| --- | --- | --- |
| `property_seeker` | User | `marketplace.preferences.manage-own` |
| `property_owner` | User | `marketplace.properties.update-own` |
| `company_admin` | OrganizationMember | `organization.profile.view`, `organization.profile.manage`, `organization.members.manage`, `organization.properties.manage` |
| `company_employee` | OrganizationMember | `organization.profile.view`, `organization.properties.update-assigned` |
| `developer` | OrganizationMember | `organization.profile.view`, `organization.properties.manage` |
| `website_admin` | User | `platform.admin.access` |

Assigned employees need a separate direct membership grant of `organization.properties.update-assigned-availability` to change availability. The grant applies only within that membership's organization and requires an active membership and an existing assignment.

Guests are anonymous. Public property reads withhold legacy title and description. The preference grant is reserved for authorization in the preferences phase. The [organization API](ORGANIZATIONS.md) uses the organization policy, membership grants and the platform gate for its respective workflows.

## Authorization and tenant boundaries

The membership row is the scope for organization roles. Spatie Teams remains disabled. Assign tenant roles to `OrganizationMember` through trusted server-side code. A user can have multiple user roles and distinct roles in each membership. Policies resolve membership through the requested organization and authenticated user, require active membership and organization state, and check grants on that membership's canonical roles. Global company roles, organization creators and platform administrators receive no implicit organization access.

Use the `marketplace.auth` middleware for protected API actions, followed by `Gate::authorize` or the route's policy middleware. For nested resources, scope model binding or query through the parent relationship and enforce the corresponding policy. Scope collection queries before retrieving records. Platform admin entry points should use `Gate::authorize('access-platform-admin')`; add explicit policies before exposing individual platform operations. For a personal property update, the policy compares the record's owner UUID to the authenticated user's UUID and requires the owner permission. Company-associated properties have a separate authorization boundary.

Policies use positive allowlists and deny by default. Spatie's automatic Gate hook is disabled. Assign permissions through canonical roles. A direct permission on a user or membership does not pass the policy, and arbitrary ability names receive no grant. No global bypass is defined.

| Condition | Protected API result |
| --- | --- |
| Missing valid session | 401 |
| Signed-in account blocked by account or verification checks | 403 |
| Active member lacks the requested permission | 403 |
| Tenant membership is missing or inactive, organization is inactive, or a nested ID belongs to another organization | 404 |
| Personal property update targets another owner's or company-associated record | 404 |

Member changes enforce a role allowlist, active-organization and membership checks, and last-admin protection. Application approval assigns the founder grant through the same membership model. Invitation acceptance assigns the employee role. Restrict changes to membership rows and role pivots to trusted application operations.

## Compatibility and rollout

1. Deploy the application and migration together. Pause public registration during rollout so an old application process cannot assign an alias after the backfill.
2. Run `php artisan migrate`, then `php artisan db:seed --class=AuthorizationSeeder`. The seeder reconciles the grants on canonical roles, preserves existing role assignments, and can be run again. It creates no users or assignments.
3. On an isolated copy, compare old Spatie `web` assignments for `seeker` and `owner` against their canonical counterparts for non-deleted users. Verify the legacy `users.role` values, IDs and UUID references are unchanged. Review any preexisting grants to names reserved by this phase before enabling the new policy checks.
4. Keep the legacy UUID `roles` table, `users.role`, the existing Spatie role table, and the original alias rows and assignments while validating compatibility. The backfill copies starter assignments only. Old `admin`, `company`, `developer`, `normal_user`, and legacy-table-only `owner` values are historical data. Review accounts with only those values or restored soft-deleted accounts through trusted workflows. No permissions are inferred from those columns.
5. The public registration contract still accepts `seeker` or `owner`. User responses keep the compatibility `roles` list and add `authorization_roles` for canonical user-level roles. Tenant roles belong to a membership and are not represented in `authorization_roles`. Treat response role lists as presentation data and enforce permissions on the server.

The data migration is additive. If rolling back the application, retain copied assignments. Removing them could revoke grants made after deployment. Verify counts and policy behavior before retiring historical data in a separate phase.

## Website administrator provisioning

Use a trusted operator shell after verifying the account holder and confirming that the account is active and email-verified.

```bash
php artisan authorization:grant-website-admin 42 --confirm-email=admin@example.com
```

The command adds `website_admin` to the exact account identified by numeric ID and email. It retains other roles, requires the authorization seeder, and refuses accounts that are inactive, suspended, deleted or unverified. Restrict shell and database access to authorized operators.

PropertyPreferencePolicy requires PropertySeeker with marketplace.preferences.manage-own on the web guard. All preference queries are scoped to the session user. See [seeker preferences](seeker-preferences.md).

Phase 11 provisions platform.verifications.review, platform.reports.review and platform.audit.view on WebsiteAdmin. Each also requires the existing platform access permission and an active verified account. Property owners and authorized organization managers may submit documents for their subjects. The original submitter and designated reviewers have private document access subject to current authorization.

Phase 12 adds an independent panel permission and resource-specific scopes. See [Administration permissions](admin-permissions.md).
