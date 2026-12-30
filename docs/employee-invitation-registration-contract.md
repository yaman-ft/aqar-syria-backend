# Employee invitation registration contract

Employee registration is invitation-only and independent from seeker/owner registration.

1. An authorized company administrator creates an invitation with `POST /api/v1/organizations/{organization}/invitations` and an email.
2. The frontend may inspect a delivered invitation with `POST /api/v1/employee-invitations/inspect` and `{ "token": "<64 hex characters>" }`.
3. The frontend registers with `POST /api/v1/employee-invitations/register` and `{ "token", "first_name", "last_name", "phone?", "password", "password_confirmation" }`.
4. The invitee may decline before registration with `POST /api/v1/employee-invitations/decline` and `{ "token": "<64 hex characters>" }`.

The server derives the invited email and organization from the hashed, single-use, expiring invitation. `organization_id`, role and permissions are prohibited. The operation creates the employee user, profile, active membership and `company_employee` membership role in one transaction. An existing account, including an existing personal identity, is rejected and remains unchanged. The response is `201`, establishes the SPA session, returns the accepted invitation and `account.account_category: employee`, and instructs the employee to verify email. Organization business access remains blocked until the email is verified.

Decline uses the invitation token as proof of access, records `rejected`, and never creates a user or membership. Raw tokens are not returned or stored by the frontend.
