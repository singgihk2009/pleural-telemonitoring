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
