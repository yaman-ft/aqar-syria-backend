# Account architecture

The backend uses one `users` table. Account category is persisted in `users.account_category`; `registration_intent`, authorization roles, organization membership and resource assignments remain separate concepts.

New public accounts are `seeker`, `owner`, or `company`. Employees are never created by public registration. An employee is created only by `POST /api/v1/employee-invitations/register` using a valid organization invitation. Employee accounts receive no personal marketplace role; the `company_employee` role is assigned to the organization membership.

Personal accounts cannot create or manage organization workspaces. Company and developer access is membership-scoped. Legacy records are not rewritten automatically. Ambiguous or incompatible records are reported as `legacy_conflict` and denied unsafe organization access until an explicit remediation workflow is completed.
