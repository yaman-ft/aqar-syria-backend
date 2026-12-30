# Organization management contract

The stateful, verified workspace is rooted at `GET /api/v1/organizations/{organization}`. Append the paths below. The server applies tenant and assignment policies before totals and pagination. Existing personal advertiser routes continue to work.

| Suffix | Filter | Projection |
| --- | --- | --- |
| /properties | availability_status | Managed property including authorized location preview |
| /listings | publication_status | Managed listing |
| /renewals | status (pending, approved, rejected, cancelled) | Existing renewal fields and review outcome |
| /contact-requests | status (new, contacted, closed) | Advertiser inbox rows |
| /verifications | None | Own receipts and current verification_status under the existing organization verification permission |
| /dashboard | None | Policy-scoped aggregate counts |

List endpoints accept page (1–10000) and per_page (1–30, default 20). Property, listing and contact lists use API resource pagination with meta.total. Renewal pagination places total at the top level. All use descending ID order. A tenant outside the actor's membership returns 404. Verification or insufficient permission can return 403. Invalid filters return 422.

Dashboard data contains total_properties, properties_by_availability, listings_by_status, active_listings, effective_expired_listings, expiring_listings, pending_renewals, incoming_contact_requests and pending_contact_approvals. Status buckets reflect persisted states. Effective expiry includes published rows past their deadline. Active listings use the public eligibility scope. The expiring window uses the configured early reminder threshold. Employees receive the subset authorized by existing assignment policies. Actors authorized to manage membership also receive active_employees and pending_invitations. See the phase report for pending capabilities.

Verified fixture excerpt from the scoped listing regression case, with a personal listing created later than the tenant listing: `GET /api/v1/organizations/{organization}/listings?per_page=1` returns the tenant listing as the first row and `meta.total: 1`.
