# Final database verification

Use a dedicated MySQL 8.4 instance and schema `telenapas_research_final`. The application checks its selected schema and pinned server UUID. The disposable verification instance uses the same schema name on its own MySQL server, secrets and network.

Apply migrations and run `php artisan telenapas:final-verify-clean` with collection disabled. Provision roles using `php artisan telenapas:final-init-roles` and authorized staff separately with `telenapas:create-staff`. The clean check reports tables containing transactions, including participant, credential, session, outcome, device, assignment and delivery data. Local staff directory and other runtime data must be empty at this checkpoint. Retain local provisioning and publication audit records. Never import a UAT dump.

Set `FINAL_APPROVED_HASHES` to a private JSON map of SHA256 values with keys `daily`, `health-itues`, `EDU-01`, `EDU-02`. Obtain genuine researcher references and the exact approved payloads first. Hash each approved JSON file using `php artisan telenapas:final-content-hash PATH`. This sorts object keys recursively and preserves list order and scalar types.

- **Daily** uses fields `version`, `approval_reference`, `effective_at`, `expires_at`, `schedule`, `questions`. Add the normal confirmation and compare-and-set fields separately at publication via the existing researcher API.
- **Education** uses `code`, `title`, `description`, integer `display_order`, ordered `references`, `approval_reference`. Include the four stored reference keys `type`, `label`, `url`, `canonical_url`, including nulls. Insert drafts via the education manager and review and publish explicitly. The new instance assigns local revision numbers. Record original UAT revision provenance separately.
- **Health-ITUES** uses `version: "1.0"`, `definition_sha256`, `contract_sha256`, `approval_reference`. The digests bind the exact files `health-itues-v1.0.json` and `health-itues-response-v1.json` under `apps/api/resources/instruments`. Set `FINAL_HEALTH_ITUES_REFERENCE` to the same genuine approval reference.

Log out after publication. When the Daily Assessment is effective, run `php artisan telenapas:final-verify-clean --ready`. The command checks zero-transaction state and the configured Daily, Health-ITUES and reviewed education publications. Archive private backups with checksum and test restore on an isolated instance before activation.

After the operator confirms the checks and authorizations, repeat with `--ready --authorize` before setting `FINAL_COLLECTION=true`. This appends a receipt bound to the private approved-content map, APP_KEY and MySQL UUID. Copying the receipt to another instance or changing the allowlist invalidates the activation gate. This procedure covers first activation. Further publication or instance changes after enrollment require separate review of collection continuity and approval provenance.
