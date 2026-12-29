# Account onboarding contract

Use Sanctum SPA cookies. Request `GET /sanctum/csrf-cookie` before `POST /api/v1/register` or `POST /api/v1/login`. Send credentials and the XSRF header on mutations. Successful registration returns HTTP 201 and establishes the web session. Use `GET /api/v1/me` on startup and after verification, invitation acceptance, or organization review. `PATCH /api/v1/me` edits the current personal profile. Email resends use `POST /api/v1/email/verification-notification`. The mail contains a signed verification URL under `/api/v1/email/verify/{id}/{hash}`.

Registration accepts exactly `seeker`, `owner`, and `company`. The required inputs are `first_name`, `last_name`, `email`, `password`, `password_confirmation`, and `account_type`. The optional input is `phone`. The response has `data` and `message`. Login and current-user reads have `data`. User fields include the existing ID, name, email, phone, status, profile, roles, authorization roles, and marketplace capabilities.

| Field in `data` | Routing |
| --- | --- |
| `email_verified_at` | A null value routes to email verification. |
| `registration_intent` | `seeker`, `owner`, `company`, or null for historical accounts. |
| `available_workspaces` | `seeker_workspace`, `owner_workspace`, `organization_workspace`, and `company_onboarding` can coexist. An unverified account receives an empty array. |
| `organization_application` | Null before submission or for an unverified account. Otherwise the latest owned application has `id`, `status`, and nullable `rejection_reason`. |
| `organization_memberships` | Active authorized memberships in active visible organizations. Each has numeric `id`, numeric `organization_id`, and scoped `roles`. |
| `account_capabilities` | Booleans `manage_profile`, `submit_organization_application`, `view_organization_applications`, `manage_notifications`. |
| `authorization_roles` | Existing user-level roles. A company can have an empty array throughout onboarding and after approval. |

For a verified company with no application, show the company information form. Use `POST /api/v1/organizations` with `organization_type` (`agency` or `developer`), `name_ar`, `name_en`, and any optional profile fields in [OpenAPI](openapi-organizations.json). The response is 201 and has `data.status: "pending"`. The applicant may read their own paginated history via `GET /api/v1/organization-applications`. A `rejected` application carries a reason. A new POST starts a separate review and keeps the original record. `active` indicates approval. `suspended` indicates the organization cannot be used as an active workspace.

Platform review occurs in Filament under Organization Applications. Approval activates the organization and grants `company_admin` on its membership in the same transaction. An approved developer application also gets the existing scoped developer role. Organization verification is a separate workflow. Use membership roles to distinguish an approved administrator from an invited employee whose accepted membership has `company_employee`. Use `GET /api/v1/organizations` and `POST /api/v1/organizations/{organization}/switch` for organization context. Server policies recheck each protected action. Notifications are available at `GET /api/v1/me/notifications` and `GET /api/v1/me/notifications/unread-count`.

Apply the additive `users.registration_intent` migration before serving the new account contract or using the updated administrator provisioning command. The nullable column leaves historical intentions unknown. An owner who also administers an organization can legitimately retain both workspaces. Review ambiguous cases individually using registration evidence and explicit account-holder authorization before making any change. Memberships, records, and historical roles require no migration apart from the new column.

See [Phase 17.2 evidence](phase-17-2-backend.md) for sanitized request and response excerpts.
