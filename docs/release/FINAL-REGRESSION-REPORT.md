# Final candidate regression report

| Check | Result |
| --- | --- |
| Full Laravel suite on disposable development MySQL | 296 passed, 5 opt-in checks skipped, 3,060 assertions. Final-only test ran separately on its own MySQL server process. |
| Final profile and clean initialization | A new local MySQL server process with a separate UUID and data directory applied migrations 01–20. Final suite passed 3 tests, 112 assertions. Setup rejected unapproved content and a missing activation receipt. Consented, exact-hash Daily and education fixtures passed explicit publication and zero-transaction attestation. |
| Final functional API | Verified six free-text codes, duplicate rejection, login, Q04 visibility, all six VAS boundaries, family submission, receipt replay, monitoring/readmission lookup and export access, Day 30 raw Health-ITUES, disabled scoring preview, WhatsApp routes, and cross-profile/collection gating. |
| TypeScript, OpenAPI, Composer, Compose config | Passed. Compose config used disposable values. The dedicated Compose instance could not be started on the Cloud host due to disk space, so the Final schema test used a separate MySQL process. |
| Dashboard and mobile | Vitest 103 passed. Jest 246 passed, including the Android home action style assertions. Lint passed with existing warnings. Dashboard build and Expo Android export passed. |
| Resolved Expo Final profile | TeleNapas 1.0.0, versionCode 1, `id.telenapas.patient`, approved HTTPS endpoint, existing EAS project ID. |
| Signed APK, physical Android, real Gmail, Firebase and deployed integration | Not verified. Use the isolated verification environment and operator-approved inbox. Deployment, build submission and live database changes were not performed. |

On two initial disposable migration attempts, MySQL correctly rejected trigger creation under an unprivileged account with binary logging enabled. The complete migration chain then passed on an empty standalone MySQL process with binary logging disabled for the test. The runbook requires operator handling of trigger privileges and a disposable backup/restore drill. See the [activation checklist](FAST-TRACK-FINAL-RELEASE.md) for outstanding evidence.

## PR #43 review follow-up

The Final-only disposable MySQL run passed 3 tests and 171 assertions. It exercised the 08:00 WIB Health-ITUES schedule and inbox transition, repeated fetch/read with one Health-ITUES row, no generation on Day 31 or with the Final collection gate closed, exact Final and UAT response markers, and all six VAS boundaries. The mocked Gmail transport accepted five eligible Yellow/Red deliveries after one temporary 451 refusal. The assigned nurse received only the assigned Yellow case. No Green delivery was staged, and the worker respected the 30-second retry delay. SMTP acceptance is provider acceptance only.

Jest covers the neutral Final local notification, repeated scheduling, the inbox read receipt and the Health-ITUES deep link. Vitest covers Final dashboard copy and its response marker. Physical Android scheduling and real email delivery still require operator verification. [Approval and exact content evidence](APPROVED-CONTENT-RECORD.md)

Follow-up local totals were Laravel 296 passed (5 opt-in skips, 3,064 assertions), Final MySQL 3 passed (171 assertions), Vitest 104 passed and Jest 247 passed. OpenAPI validation, typecheck, lint, dashboard build and Final Expo export passed. The repository Daily verifier reproduced the PR #26 mirror hash, accepted an exact fixture export and rejected a changed Q02 option order.

## Final notification P2 follow-up

The Final worker checks SMTP readiness before touching outbox claims. The disposable Final test compares the complete pending delivery rows before and after disabling SMTP and verifies zero calls to the mail transport. Re-enabling SMTP processes the same rows. A genuine temporary 451 response still observes the retry delay. The test verifies assignment filtering and Yellow/Red email instructions for both nurse and researcher recipients. Nurse-only monitoring and enrollment access remain forbidden. The isolated Final run passed 3 tests and 185 assertions. UAT keeps existing retry and email behavior.
