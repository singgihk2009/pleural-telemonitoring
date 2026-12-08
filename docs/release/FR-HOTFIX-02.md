# FR-HOTFIX-02 Research Final email operational readiness

The previous directory saved a replacement directly into the delivery row, retiring the active destination before verification. It also required the SMTP smoke-test gate and a per-address environment allowlist to issue a ten-minute OTP. An accepted SMTP message only establishes that the Gmail SMTP server accepted the submission.

This release stages a separate encrypted replacement and records each nonclinical test with an exact destination binding, UUID reference, timestamp, operator and controlled SMTP result. After the recipient confirms actual receipt over the team's official coordination channel, an authorized operator records that confirmation and activates the replacement. OTP remains an alternative. Old verified rows retain their eligibility and display as legacy verification when evidence of their verification method is unavailable.

## Changes and authorization

- `OperationalEmailController`, `routes/api.php` and the OpenAPI contract implement the Research Final directory, pending replacement, test, receipt confirmation, OTP, cancellation and deactivation.
- `2026_12_08_000021_add_operational_email_confirmation.php` adds the nullable activation method plus replacement history and test evidence tables. Existing rows and outbox foreign keys are preserved. Activated addresses use the existing dispatcher eligibility fields and separately store `ADMIN_CONFIRMED` or `OTP_VERIFIED`.
- The Gmail transport sends nonclinical references and OTP messages. The dispatcher serializes SMTP delivery with destination changes, rechecks destination ownership and cancels obsolete pending deliveries. Existing SMTP claim, retry and uncertainty handling applies.
- The dashboard shows current and pending addresses, delivery outcome and recipient confirmation separately. The previous Final email mutation routes are closed. Contact and assignment management and Synthetic UAT retain their previous workflows.

| Principal | Read | Stage, test, confirm, verify, cancel, deactivate |
| --- | --- | --- |
| Active ADMIN_IT | Eligible staff | Yes |
| Active PENELITI_UTAMA | Eligible staff | Own address and eligible monitoring or backup nurse addresses |
| Active PERAWAT_PEMANTAU or PERAWAT_CADANGAN | Own status | Denied |
| PENILAI_HASIL, prohibited mixed roles, patient principals, inactive or unauthenticated users | Denied | Denied |

The server checks the active staff and Research Final guards, validates addresses, and requires a recipient authorization attestation before staging. Activation requires either the latest accepted test on the exact pending change and explicit recipient confirmation, or the latest valid OTP. Confirmation references expire after seven days. OTP is hashed with the application key and a challenge-specific reference, with five attempts, a 60-second resend interval, database-backed quotas of five sends per staff account and per destination per hour, and 30 sends globally per hour. Test and OTP sends share these limits. Audit events store server codes and evidence identifiers. SMTP errors are reported as controlled outcomes. Recipient authorization and activation evidence are stored in the deployment database.

## Configuration and migration

Retain the existing configured Gmail mailer, email channel, SMTP infrastructure settings, database cache for authentication rate limits, Research Final profile and attestation. `TELENAPAS_NOTIFY_OTP_MINUTES` is optional and defaults to 60, bounded to 15–120 minutes for Research Final. Operational tests and OTP use the authenticated staff workflow. The existing smoke-test gate and legacy verification allowlist keep their existing scope. No per-address environment change is required for this workflow. Keep WhatsApp and FCM disabled.

Use separate API and dashboard artifacts. A forward database migration is required. Android and APK builds are unaffected.

## Isolated verification

Use a fresh MySQL 8.4 instance with a disposable `_test` schema for the normal Laravel suite. Use a second isolated instance named `telenapas_research_final` for the opt-in suite. Run migrations on both and run these commands from `apps/api` with each disposable database selected by its connection settings.

```bash
composer validate --strict
composer lint
composer test
TELENAPAS_FINAL_DISPOSABLE_TESTS=1 php artisan test --filter='ResearchFinalTest|OperationalEmailTest'
```

The opt-in suites use fabricated records and fake Gmail transport. Run the four migration lifecycle checks and concurrency fixtures separately as described in the CI workflow. From the repository root run dashboard tests, typecheck, lint, OpenAPI validation and the production dashboard build.

## Nginx allowlist

Use the existing restricted staff ingress and upstream. Merge the following exact method/path pairs into the existing allowlist. Match the normalized URI separately from the HTTP method. Restrict `{staff}` to decimal digits and anchor the full patterns.

| Method | Path |
| --- | --- |
| GET | `/api/v1/research/notification-emails` |
| PATCH | `/api/v1/research/notification-emails/{staff}` |
| POST | `/api/v1/research/notification-emails/{staff}/test` |
| POST | `/api/v1/research/notification-emails/{staff}/otp` |
| POST | `/api/v1/research/notification-emails/{staff}/verify` |
| POST | `/api/v1/research/notification-emails/{staff}/confirm` |
| POST | `/api/v1/research/notification-emails/{staff}/cancel` |
| POST | `/api/v1/research/notification-emails/{staff}/deactivate` |

Forward the existing bearer header. Retain existing staff-login, logout, workspace access, and approved monitoring, directory and assignment routes. Remove Final-only allowlist entries for the retired legacy email PATCH/DELETE and OTP challenge/verify routes where they are explicitly listed. Preserve patient ingress restrictions and test the new configuration with `nginx -t` before reload.

## Approved rollout and rollback

1. Record the current API, worker, dashboard and Nginx release versions. Use the established encrypted Research Final backup procedure for the MySQL database, deployment configuration, application key and approval files. Verify restoration on a separate instance. Review the destination inventory with the principal researcher. [Research Final deployment runbook](FINAL-DEPLOYMENT-RUNBOOK.md)
2. Pause the Final dispatcher for the cutover and allow in-flight SMTP work to finish. Stage the new API and same-origin dashboard. Verify the target database name and UUID against the approved Research Final values, then apply `php artisan migrate --force` from the staged API. Confirm the new migration with `php artisan migrate:status`. Deploy the staged API and dashboard together and reload the dispatcher code and Nginx after configuration checks. Preserve the current collection and attestation settings.
3. Check existing staff access and use the email workflow below. If an old destination is unauthorized, deactivate it before the dispatcher resumes. If confirmation is pending, keep that recipient inactive unless the principal researcher explicitly confirms the old destination is authorized. Verify that the worker is running the new release when resuming dispatch.
4. To roll back, pause dispatch, restore the prior API, worker, dashboard and Nginx artifacts, and keep the additive schema and all activation evidence. Use the backup for recovery only on an isolated instance until changes after the backup are reconciled. The migration refuses to drop populated evidence tables. Verify authorized destinations and delivery queues before resuming the older worker.

## Activate the two official recipients

| Staff ID | Role | Official notification email |
| --- | --- | --- |
| 2 | PENELITI_UTAMA | nuramrihusna@gmail.com |
| 3 | PERAWAT_PEMANTAU | rijal.fahrezi@gmail.com |

1. In **Pengaturan Penelitian → Penerima Notifikasi**, select the intended staff member. Distinguish their login email from their notification email. Confirm with the principal researcher whether either previous address is unauthorized. Use **Nonaktifkan Email** on an unauthorized active destination immediately. The legacy candidate for staff 2 should remain inactive. Verify the old temporary addresses are inactive or retired before resuming dispatch.
2. Confirm with each recipient over the official coordination channel that the official address may receive notifications. Enter it under **Ganti Email Notifikasi**, attest authorization, and save.
3. Select **Kirim Email Test** for the pending address. Record its UUID reference and controlled SMTP result. If the result is failed or uncertain, inspect the configured infrastructure and respect the resend countdown. The earlier direct smoke references are operational context only. Use the new dashboard-generated references for activation.
4. Ask the recipient to find the message and report the reference through the official coordination channel. Wait for their explicit receipt confirmation. Enter their reference, check the receipt attestation, and select **Konfirmasi Penerimaan dan Aktifkan**. This workflow uses the recipient's confirmation and requires neither OTP nor operator access to their inbox.
5. Verify that each official address is active with method **Konfirmasi administratif**, the correct reference, and confirmation timestamp. Check the audit records and review obsolete pending delivery cancellations. Keep the documentary evidence of recipient confirmation in the approved operations channel.

## Go-Live readiness checklist

- Both approved destinations are active and actual test receipt was independently confirmed.
- Each activation has the correct actor, method, timestamp and reference. SMTP acceptance and receipt confirmation are recorded separately.
- Obsolete destinations are inactive or retired. The worker has no pending work addressed to a retired destination.
- Isolated routing tests prove yellow and red delivery eligibility and no green alert emails. Confirm the live dispatcher is running and inspect its controlled status without creating a clinical fixture in Research Final.
- Existing Research Final data, collection settings, attestation, and ingress restrictions are intact. Go-Live remains a separate approval.
