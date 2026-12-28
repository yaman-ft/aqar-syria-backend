# Organization API checkpoint

The existing [Organizations OpenAPI](openapi-organizations.json) remains the contract for applications, profile updates, memberships, invitations and role-scoped access. The current context endpoints are `GET /api/v1/me/organization-context`, `DELETE /api/v1/me/organization-context`, and `POST /api/v1/organizations/{organization}/switch`. Context selection does not confer membership or permission.

Organization verification submission is `POST /api/v1/organizations/{organization}/verifications`. See [Verification](verification.md) for private document handling and review. Property and listing APIs continue using their existing organization authorization paths.

This checkpoint does not add organization dashboard aggregates, contact approval privileges or developer project and unit management. The existing contracts should be used for organization and employee integration until the new capabilities have integration evidence.
