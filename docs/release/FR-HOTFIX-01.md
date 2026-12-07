# FR-HOTFIX-01 Research Final nurse monitoring access

Baseline `18e5c34fb8c8b70377b04d6113bb0fe09f8f3b17`.

Staff authentication issued a valid token, but the workspace handshake required Participant create permission for non-administrators. The dashboard accepted enrollment or staff-directory access and revoked the token when the handshake failed. The monitoring controller also used the enrollment gate for its list and case actions.

The handshake now returns `monitoring_only: true`, `research_final_enabled: true`, `can_manage_enrollment: false`, and `staff_directory_only: false` for eligible active Research Final nurses. The dashboard opens the nurse workspace after this response. The workspace reuses the monitoring filters, pagination, and case actions with Research Final labels. It shows an assignment empty state and clears case data on authorization failure or expiry.

## Authorization

| Principal | Staff workspace | Research Final monitoring | Administration and export |
| --- | --- | --- | --- |
| Active ADMIN_IT | Staff directory | Existing clinical grants apply to participant read APIs only. The monitoring workspace remains unavailable. | Existing staff-directory permissions |
| Active PENELITI_UTAMA | Enrollment | Existing researcher access | Existing researcher permissions |
| Active PERAWAT_PEMANTAU | Monitoring only | Current PEMANTAU assignments | Denied |
| Active PERAWAT_CADANGAN | Monitoring only | Current CADANGAN assignments | Denied |
| Inactive staff or expired token | Denied | Denied | Denied |
| PENILAI_HASIL, including nurse combinations | Staff workspace denied | Existing assessor blinding applies | Staff workspace denied |
| Patient principal | Denied | Existing patient routes and self-access rules | Denied |

The nurse case list, pagination and aggregate counts use intervention assignments whose start has passed and whose end is still in the future or unset. Nurses see Research Final V2 case data, without notification delivery internals. An out-of-scope case ID returns 404 for each case action. Updates use the same participant lock as assignment changes, recheck current assignment and token authority, and use the existing transition and audit logic. Collection activation still gates monitoring. Global UAT actions, enrollment, credentials, instruments, staff administration and unrestricted research exports retain their authorization rules.

## Research Final Nginx allowlist

The nurse dashboard requests the following API routes. Preserve static dashboard asset handling and existing principal researcher and IT routes. The legacy path segment is shared with existing Research Final code.

| Method | Path | Purpose |
| --- | --- | --- |
| POST | `/api/v1/auth/staff/login` | Staff authentication |
| GET | `/api/v1/research/access` | Workspace capability |
| GET | `/api/v1/research/synthetic-monitoring` | Scoped cases with optional `page`, `level`, `state` and `date_wib` query parameters |
| POST | `/api/v1/research/synthetic-monitoring/{case}/contact` | Record contact time |
| POST | `/api/v1/research/synthetic-monitoring/{case}/repeat-schedule` | Schedule a yellow-case reassessment |
| POST | `/api/v1/research/synthetic-monitoring/{case}/follow-up` | Advance the existing follow-up state |
| POST | `/api/v1/auth/logout` | Revoke the current staff token |

Match `{case}` as a UUID and constrain each route to the method shown. Keep the same-origin dashboard API configuration and forward the bearer authorization header and query string. Preserve existing network and ingress restrictions.

## Operator rollout and rollback

1. After review and approval, stage the new API and dashboard artifacts using the existing [Research Final deployment runbook](FINAL-DEPLOYMENT-RUNBOOK.md). Build the dashboard with Node 24, the repository-pinned pnpm and `VITE_API_BASE_URL=/api/v1`. Keep the prior API release and dashboard root ready.
2. Check the route and method inventory against the existing Nginx allowlist, run `nginx -t`, and release the API and dashboard together in the approved window. Retain the current Research Final collection setting, database configuration and attestation.
3. Check the API health, administrator and researcher entry, and nurse login and logout over the restricted staff ingress. Use an authorized nurse account and the existing assignment list. A nurse with no current assignments should see the empty state. Perform case-write validation on disposable test data only.
4. For rollback, restore the prior API release and dashboard root and revert any allowlist edits made for this hotfix. Reload the affected services, verify health, and confirm administrator and researcher access. Existing case events remain in the database.

This hotfix requires neither a database migration nor an Android rebuild. Deployment, patient ingress, and Research Go-Live are separate operator decisions.
