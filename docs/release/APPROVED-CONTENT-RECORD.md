# Researcher content approval · 7 December 2026 (WIB)

The project owner reported explicit researcher approval on 7 December 2026 for the reviewed Android Synthetic UAT 1.0.2 application, exact Daily VAS/Q01–Q08 content, Health-ITUES 1.0 with all 20 statements, and EDU-01/EDU-02 v3. This record cites the operator baseline and the approval reported in the PR #43 follow-up. Retain the original approval communication in the institution’s evidence archive. No formal approval reference was supplied in that follow-up. Only the actual archive identifier or other genuine documented reference may be entered into the publication configuration. The technical UAT receipt is historical evidence.

## Daily content mapping

The repository’s PR #26 publication script prefixes question codes and leaves question labels, option order, values and required flags intact. The checked-in source is [the PR #26 review artifact](../uat/pr26/daily-assessment.release-candidate.json), and the reconstructed question mirror reproduces the legacy runtime hash. The Final mapping changes only question codes.

| UAT code | Final code | Ordered answer values |
| --- | --- | --- |
| SYNTHETIC_UAT_Q01 | Q01 | NO, YES |
| SYNTHETIC_UAT_Q02 | Q02 | NONE, MILD_MODERATE, SEVERE |
| SYNTHETIC_UAT_Q03 | Q03 | NO, YES |
| SYNTHETIC_UAT_Q04 | Q04 | NO, YES |
| SYNTHETIC_UAT_Q05 | Q05 | NO, YES |
| SYNTHETIC_UAT_Q06 | Q06 | NO, YES |
| SYNTHETIC_UAT_Q07 | Q07 | NO, YES |
| SYNTHETIC_UAT_Q08 | Q08 | NO, YES |

All items are optional and visible, including Q04. Q02 retains Tidak / Ringan-sedang / Hebat. Q08 remains one item. Omitted symptoms remain unanswered. VAS classification still uses the current VAS alone.

- Repository UAT mirror question SHA256: `6efc50cdab1a16a35f42edf5c16163298daeb829f3125660cfe33b3d741752a8`.
- Final content SHA256 over canonical schedule and questions (sorted object keys, preserved arrays, unescaped Unicode, compact UTF-8 JSON): `1e216a3179ae843a2847f56e68190dd02c59a92db195f99c24fad833befdbd92`.
- PR #26 review source file SHA256: `124c462e248577b619075c922d25ba59de8476959fc9517c58a47aadedc95b2b`.

Before activation, obtain the active setting 2 content-only export using its stored question order and option rows (map option IDs to stored values and labels). The JSON must have only `schedule` and `questions` at the root. Run `python3 scripts/verify-final-daily.py PATH`; stop on any mismatch. This export was not supplied. The repository artifact stays `DO-NOT-PUBLISH`. Final publication still requires the exact authorized content, new publication metadata and the existing CAS and confirmation procedure.

## Health-ITUES and education

The committed Health-ITUES v1.0 definition has 20 statements. The file hashes pinned in the Final collection gate are:

| Artifact | SHA256 |
| --- | --- |
| `apps/api/resources/instruments/health-itues-v1.0.json` | `e4c1b69e69931dc223188a726cafc91ff4aaf6386049fe67770a94352b377e39` |
| `apps/api/resources/instruments/health-itues-response-v1.json` | `1171fd25529de7461bcde7eb3aa0193a99a53dbd0d62fdc7f60af2c1ecdc80d7` |

The stored response-version hash reproduced by the application from these files is `145946981b1c3f62dcf4c48d0b5f264ecf186e940ce906c18331d1a4c9c38508`, matching the operator evidence. Raw answers remain independent of scoring. Day 30 is the single reminder target; the existing form opening and closure behavior is unchanged.

EDU-01 Tanda Bahaya and EDU-02 Teknik Napas Pursed Lip Breathing dan Diafragma were approved at UAT v3. Obtain the exact v3 snapshots, verify labels, body, links and order, and retain source hashes before the authorized publication procedure. EDU-03 and EDU-04 remain unpublished. Exclude synthetic-only topics.
