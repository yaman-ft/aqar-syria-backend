# Phase 14.5 authorization boundary

The `web` guard identifies one browser session. A marketplace identity can use `spa.auth`; verified marketplace routes apply their domain policies as well. Website administrator roles and existing Filament session markers are rejected by the marketplace boundary. A valid marketplace sign-in rotates the session and clears stale panel and organization markers. Platform APIs under `/api/v1/admin/**` and Filament require current admin authority and the session marker created by Filament login. Admin API routes also enforce the required MFA enrollment check. Laravel's per-action policies still apply. Filament remains a separate browser entry and continues its normal MFA challenge.

A verified marketplace customer may hold both seeker and owner roles. Company admin, employee and developer grants are membership-scoped. Legacy role fields remain for compatibility. `RoleAuthorization` queries canonical role and permission joins for eligibility. Personal self-service remains available to authenticated legacy marketplace accounts. Membership/assignment changes are checked by the corresponding policy; the UI's workspace links use the limited `marketplace_capabilities` response.

| Route family | Server enforcement |
| --- | --- |
| Profile, verification resend and account | Active marketplace session |
| Preferences, matching, favorites and sent contacts | Verified marketplace session plus seeker policies and subject ownership |
| Advertiser properties, assignments, images, listings, renewal and contact inbox | Verified marketplace session plus own-property or active organization grants and assignment checks |
| Applications, organizations, organization switching, members and invitations | Verified marketplace session plus application ownership or active scoped membership, and explicit membership grants |
| Verification, reports and notifications | Verified marketplace session plus subject, submitter or recipient scope. Platform review is separate |
| Moderation, admin reports and verification, audit and admin media | Current Filament context and corresponding platform grants |
| Filament user administration and resources | Filament login and MFA policy plus resource authorization. User status controls cannot suspend platform administrators |

Console operators use `authorization:grant-website-admin` and `authorization:revoke-website-admin` with a numeric target and matching verified account email for grants. Grant rejects personal marketplace roles and organization memberships. Revoke preserves another eligible administrator. Successful role changes are logged and invalidate database sessions and remember-me state. No Filament role-editor grants global admin privileges. For installations relying on process logs, retain and restrict console audit logs.

Existing mixed identities retain their records and roles and may operate only in the administration context if otherwise eligible. Resolve each account by creating a separate verified administrative identity using the controlled provisioning path, confirming access and MFA, and obtaining approval for the specific legacy role change. Preserve marketplace data and memberships. Review role conflicts read-only with canonical user roles and organization membership joins; never use email or legacy role strings as proof of privilege.

