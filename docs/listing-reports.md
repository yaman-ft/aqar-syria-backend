# Listing reports

An active email-verified account can POST /api/v1/me/reports with {"listing_id":42,"reason":"incorrect_price","description":"The displayed price is incorrect"}. Reasons are fraud, misleading_information, duplicate_listing, inappropriate_content, incorrect_price, unavailable_property and other. Descriptions are optional and limited to 2000 characters. The listing must be publicly visible at submission. One open or under_review report per reporter/listing is enforced by a partial unique index. Duplicate reports return 409. LISTING_REPORTS_PER_MINUTE defaults to 4.

GET /api/v1/me/reports and GET /api/v1/me/reports/{report} expose the sender's history, including after the listing expires or is deleted. Advertisers receive no access through listing ownership. Platform reviewers need platform.reports.review. They can move open to under_review, resolved or dismissed, and can resolve or dismiss under_review. Final states are terminal. PATCH /api/v1/admin/reports/{report}/status takes status and a reason up to 1000 characters. The decision, actor and timestamp are written atomically with audit and outbox records. Use the existing ManageListing moderation policy and action for a separate suspension decision.

[API contract](openapi-reports.json)
