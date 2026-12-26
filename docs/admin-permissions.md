# Administration permissions

Every resource requires the canonical website_admin role, an active verified account, platform.admin.access and platform.panel.access. Platform permissions use the web guard. The panel session is established through the admin login and remains valid only for the same account and session ID.

| Permission | Scope |
|---|---|
| platform.accounts.manage | Safe account inspection and ordinary account status changes |
| platform.properties.view | Read-only property inspection |
| platform.reference.manage | Catalog inspection and supported label edits and creation |
| platform.verifications.review | Verification queue, private attachments and decisions |
| platform.reports.review | Report moderation and restricted report details |
| platform.audit.view | Read-only trust audit feed |
| platform.system.view | Read-only system counts |

Listing moderation, renewals and organization applications reuse platform.admin.access and their existing transactional domain actions. Platform REST routes also require the Filament session boundary. Dedicated administrator grants and revocations are operator commands. Ordinary account status changes cannot target website administrators. See [Phase 14.5 authorization](phase-14-5-authorization.md).
