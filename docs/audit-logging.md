# Trust audit logging

trust_audit_entries records successful verification and report transitions. It stores actor ID, subject kind and ID, previous and next state, timestamp and the audit row identifier. Reasons are stored on the restricted business records. The audit feed carries no request bodies, contact details, filenames or document contents. Existing listing, renewal, organization application and contact decision records retain their own history.

GET /api/v1/admin/audit-logs requires platform.audit.view on an active verified website administrator. It supports page and per_page with a 50-row maximum. The application exposes a read-only feed. Database administrators still control storage and backups.

Phase 12 should call ManageVerification::review, ManageListingReport::review, ManageListing::moderate and ManageOrganization::review. Reuse TrustPolicy and PlatformPolicy for permissions. Direct writes to status columns bypass the transaction, audit and outbox invariants.
