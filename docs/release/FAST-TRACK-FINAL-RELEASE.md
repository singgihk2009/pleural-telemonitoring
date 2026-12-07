# FR-FAST-01 · TeleNapas Research Final 1.0.0

This review candidate adds a dedicated Research Final profile and solid-blue Android actions. Enrollment and patient login use the existing free-text field and PIN lifecycle. Codes retain case, leading zeros, punctuation and internal spaces. Existing request/input handling trims outer whitespace. The Synthetic UAT prefix policy stays in its own profile. Final isolation uses consent provenance and the dedicated database.

Final reuses VAS V2, the discharge calendar, optional ordered Q01–Q08, access controls, offline receipts, staff assignments, readmission, raw Health-ITUES and email delivery. The provisional scoring endpoint is disabled in Final. Automated WhatsApp outbound and FCM remain disabled.

## Activation gates

- [x] Researcher approves the reviewed Android Synthetic UAT APK and content on 7 December 2026. [Approval and evidence](APPROVED-CONTENT-RECORD.md)
- [ ] Operator reconciles the served dashboard artifact to PR #41 source.
- [ ] Archive the original approval and configure its genuine reference. Verify the active Daily setting and education v3 exports against the approved content before explicit publication.
- [ ] Operator verifies MySQL isolation and backup/restore, verifies staff/recipient access and exercises Yellow/Red email and no Green email on a synthetic verification instance. Verify notification failure and acknowledgement separately.
- [ ] Operator confirms package signing and versionCode compatibility. Verify signed APK and physical Android flows, including Final profile, red screen, offline sync and contact revocation.
- [ ] Run the zero-transaction readiness check on the handover instance. Approve HTTPS cutover and dispatch manually.

See [baseline](APPROVED-BASELINE-AND-DIFF.md), [operator runbook](FINAL-DEPLOYMENT-RUNBOOK.md), [database verification](CLEAN-DATABASE-VERIFICATION.md), and [regression evidence](FINAL-REGRESSION-REPORT.md).
