# Contact approval contract

`POST /api/v1/advertiser/contact-requests/{contactRequest}/decision` requires the existing verified cookie session and advertiser inbox access. Send one of:

```json
{"decision":"approved","consent":true}
```

```json
{"decision":"rejected"}
```

```json
{"decision":"revoked"}
```

New requests begin pending. Historical requests have a null decision. Pending may become approved or rejected. Approved may become revoked. CRM status remains independent. A closed CRM request with a pending decision still blocks another request for the same seeker and listing. The transaction rechecks the recipient scope and locks the listing and contact before deciding. The reviewer and decision time are retained.

Approval snapshots the current WhatsApp number from an eligible published listing. Supply an international number with a leading plus sign and 8–15 digits. Spaces, parentheses, and hyphens are removed. A missing or invalid number or consent returns 422. Unavailable requests or listings return 404. Competing or repeated decisions return 409. Successful decisions return 200.

Only the original authorized requester can see `data.approved_contact: {"channel":"whatsapp","url":"https://wa.me/…"}` in the sent detail endpoint. The number is encrypted at rest. Revocation clears the stored number and prevents subsequent disclosure. A previously copied destination remains outside platform control. Contact outbox transitions use type contact and transitions approved, rejected, and revoked. The system uses the existing in-app and email pipeline. WhatsApp is click-to-chat. Automated delivery would require a separately scoped official WhatsApp Business Platform integration with opt-in, credentials, templates and delivery handling.
