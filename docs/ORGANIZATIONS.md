# Phase 04 organizations

## Compatibility and rollout

Extend the existing bigint organization and membership records in place. The existing agency-like organization type `company` remains readable. New applications use `agency` or `developer`. Legacy `companies`, `agents`, `developers` and their UUID references are preserved. No legacy row implies a new scoped role or approval; reconcile legacy businesses through an explicitly reviewed mapping.

New applications are identified by `application_submitted_at`, so historical pending rows cannot be approved implicitly. Existing Spatie role assignments on `OrganizationMember` remain the authorization mechanism. Run the existing authorization seeder after the migration to install the profile management grant.

```sh
php artisan migrate
php artisan db:seed --class=AuthorizationSeeder
```

Rehearse the migration and authorization seeder on an isolated PostgreSQL copy with existing organization memberships. Compare organization IDs, member IDs and Spatie assignments before and after the migration. The migration is forward-only because reversing a populated application or invitation history would discard records.

## Application and profile lifecycle

A verified account submits an agency or developer application. Its creator can see the application and its decision. An independent website administrator can review pending applications. Approval atomically activates the organization and creates the founder membership with `company_admin`. The founder of a developer organization also receives the scoped `developer` role. Rejection records a reason with no membership grant. The application stores the reviewer and review date. Organization verification is a separate state. Both application decisions leave it unchanged, and Phase 04 begins every new organization application as `unverified`.

The hardening migration resets unsupported verification states on Phase 04 application records and revokes existing pending invitations created before delivery confirmation was tracked. Application decisions, reviewer details, membership grants, and invitation history are retained. Before migration, review any Phase 04 rows manually verified outside the application and retain independent evidence for reconciliation. Pause organization approval and invitation traffic and drain the prior application version during the upgrade. Reissue outstanding invitations after rollout.

An authorized organization administrator can edit ordinary profile fields. The names serve as display names. Registration and license numbers and organization type are protected after submission. Logo and cover URLs are HTTPS references; file upload is outside this phase. Location uses a UUID from the active reference hierarchy. Working hours store one same-day interval or a closed value per weekday in the organization's local time.

## Tenant authorization

The tenant is the organization. Each user has a distinct membership per organization. Spatie attaches the role to the membership ID through `model_has_roles`. Laravel policies evaluate the active user, verified email, organization status, active membership and that membership's permission grant. A membership grant in one company has no authority in another company. A platform administrator can moderate applications and must separately qualify for tenant access.

The organization list filters these requirements in SQL. Nested membership lookups resolve under the requested organization. Organization profile view is available to active members with that grant. Profile edits, invitation management and member management require the applicable company-admin grants. Admins can promote eligible members to `company_admin`, return them to `company_employee`, activate them or suspend them. Permissions come from the assigned canonical roles. Direct permission input and tenant assignment of `developer` or platform roles are rejected. An organization row lock serializes membership role and status changes to protect its last active eligible administrator.

Lists, session context and ordinary member profile reads use the public-field projection. It contains identity, names, type and status. Access to these endpoints still requires the organization membership. The administrator profile and authorized application views use a private contract containing legal numbers, contact fields, exact address and the rest of the profile. Public directory routing remains outside this phase.

The session stores the selected organization ID as a UI preference bound to the current account. The context endpoint checks the selection again and clears it if access is lost. Each tenant endpoint authorizes its own organization ID. Application owners, platform reviewers and matching invitation recipients use the narrow pre-membership flows described here.

## Invite delivery and response

An active company administrator can send a 72-hour employee invitation by email. The database stores a SHA-256 digest of a random 256-bit token, the normalized recipient email, expiry and outcome. The raw token appears in the email's URL fragment and is omitted from the API responses. The Angular route at `SPA_URL/organization-invitations/respond` should read and clear the fragment, keep the token in memory through authentication, and submit it in the JSON body after the recipient signs in with the verified email. Initialize Sanctum CSRF before mutation.

Acceptance creates an employee membership and consumes the invitation in one transaction. Rejection consumes the invitation without a membership. The organization and issuing admin must still qualify at response time. Membership suspension or demotion revokes the issuer's pending invitations during the same tenant transaction.

Create and reissue use the same POST endpoint. Reissue revokes the existing pending invitation for that normalized email and generates a new token. An invitation can be used after Laravel confirms transport acceptance and records `delivery_confirmed_at`. An explicit delivery failure revokes the pending invitation. A process interrupted between delivery and confirmation leaves the invitation unusable. If creation returns `mail_sent: false`, or no response reaches the caller, check the relay and reissue. An accepted SMTP message can still bounce downstream.

Configure Laravel's actual default mailer as SMTP. For implicit TLS use `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtps` and `MAIL_PORT=465`, with the provider's host and credentials. Remove conflicting URL overrides. Laravel resolves the transport before the application renders the token. The invitation path permits Symfony's SMTP transport and a test-only in-memory transport. Log and composite transports and configured recipient redirects are blocked. Transport exceptions produce a generic warning without SMTP diagnostics. Keep application debug disabled, avoid runtime recipient overrides, and exclude invitation request bodies and email contents from observability and proxy logs.

## API

All routes below are under `/api/v1`. See [OpenAPI](openapi-organizations.json) for request and response schemas. Collection responses are paginated.

| Workflow | Routes |
|---|---|
| Application | `POST /organizations`, `GET /organization-applications` |
| Platform review | `GET /admin/organization-applications`, `POST /admin/organization-applications/{application}/decision` |
| Organization profile | `GET /organizations`, `GET /organizations/{organization}`, `PATCH /organizations/{organization}` |
| Members | `GET /organizations/{organization}/members`, `PATCH /organizations/{organization}/members/{membership}` |
| Invitations | `GET /organizations/{organization}/invitations`, `POST /organizations/{organization}/invitations`, `POST /invitations/accept`, `POST /invitations/reject` |
| Session context | `POST /organizations/{organization}/switch`, `GET /me/organization-context`, `DELETE /me/organization-context` |

## ERD

```mermaid
erDiagram
    USERS ||--o{ ORGANIZATIONS : submits
    USERS o|--o{ ORGANIZATIONS : reviews
    LOCATIONS o|--o{ ORGANIZATIONS : locates
    USERS ||--o{ ORGANIZATION_MEMBERS : holds
    ORGANIZATIONS ||--o{ ORGANIZATION_MEMBERS : contains
    ORGANIZATIONS ||--o{ ORGANIZATION_INVITATIONS : issues
    ORGANIZATION_MEMBERS ||--o{ ORGANIZATION_INVITATIONS : invites
    USERS o|--o{ ORGANIZATION_INVITATIONS : responds
    ORGANIZATION_MEMBERS ||--o{ MODEL_HAS_ROLES : scoped_assignment
    PERMISSION_ROLES ||--o{ MODEL_HAS_ROLES : role
    PERMISSION_ROLES ||--o{ ROLE_HAS_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_HAS_PERMISSIONS : permission

    ORGANIZATIONS {
        bigint id PK
        bigint created_by FK
        bigint reviewed_by FK
        uuid location_id FK
        string organization_type
        string slug UK
        string status
        string verification_status
        datetime application_submitted_at
    }
    ORGANIZATION_MEMBERS {
        bigint id PK
        bigint organization_id FK
        bigint user_id FK
        string membership_status
    }
    ORGANIZATION_INVITATIONS {
        bigint id PK
        bigint organization_id FK
        bigint invited_by_membership_id FK
        bigint responded_by FK
        string email
        string token_hash UK
        string status
        datetime expires_at
    }
    MODEL_HAS_ROLES {
        bigint role_id PK, FK
        bigint model_id PK
        string model_type PK
    }
```

The membership table retains unique organization and user pairs. An invitation's issuing membership must reference the same organization through a composite foreign key. A partial unique index allows one pending invitation per organization and email. Spatie's polymorphic `model_has_roles` also stores user-level roles; `model_type` distinguishes the two subjects.
