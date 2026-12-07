# Research Final operator runbook

Use a new release directory and separate MySQL host instance, volumes, database password, APP_KEY and backup destination. Keep UAT and rehearsal on their current routes. Record their current Git revisions, Nginx roots, server UUIDs and deployment checksums. Back up across distinct targets and validate restore on separate instances.

1. Check out the reviewed SHA in the new release folder. Verify its clean status and checksum. Set `FINAL_ENV` to the mode-0600 operator configuration file containing independent keys. Keep collection, SMTP and smoke gates false.

   ```sh
   final() { docker compose --env-file "$FINAL_ENV" -f compose.research-final.yaml "$@"; }
   final config --quiet
   final up -d --wait mysql
   final exec -T mysql sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" "$MYSQL_DATABASE" -Nse "SELECT DATABASE(), @@server_uuid"'
   ```

   Compare UUIDs and schema; pin the new value in `FINAL_MYSQL_UUID`. The migration includes MySQL triggers. Use an administrator-approved migration account or temporarily allow trigger creation on this dedicated instance only and restore that server setting afterward. MySQL DDL can partially apply. Inspect the migration report before any retry.

   ```sh
   final up -d api
   final exec -T api php artisan migrate --pretend --force
   final exec -T api php artisan migrate --force
   final exec -T api php artisan telenapas:final-verify-clean
   final exec -T api php artisan telenapas:final-init-roles
   final exec api php artisan telenapas:create-staff
   ```

2. With Node 24 and pinned pnpm, run `pnpm install --frozen-lockfile` and `VITE_API_BASE_URL=/api/v1 pnpm build`. Stage dist in a new Nginx root and proxy `/api/v1/` to `127.0.0.1:18043`. Check `nginx -t`, the restricted HTTPS preview, API health and disabled Final collection. Maintain separate UAT and rehearsal roots.
3. On the separate disposable verification instance only, use synthetic fixtures and mocked or explicitly authorized test inboxes. Run the [database procedure](CLEAN-DATABASE-VERIFICATION.md) with researcher-approved data for handover. Log out staff used for publication and run the clean readiness check before enabling handover collection. Restore and verify the handover backup on an independent instance before cutover.
4. Verify package history and the approved signer. The proposed package `id.telenapas.patient` and versionCode 1 require compatibility confirmation. Only after approval, in `apps/mobile` run `npx --yes eas-cli@latest build --platform android --profile research-final --non-interactive --wait`. Compare APK signer, package, SHA256, install and protocol behavior. Keep Research Pilot and Synthetic UAT credentials separate.
5. Keep patient ingress closed. In the disposable verification environment, run the SMTP configuration check and smoke test with its authorized test inbox. Confirm that the responsible researcher and assigned nurses can use their approved coordination channel. Final nurse alerts direct staff to that channel and the responsible researcher. Researcher alerts direct authorized staff to the dashboard. [SMTP runbook](../uat/PR-41.md)
6. After operator approval and clean handover verification, enable `FINAL_COLLECTION` behind restricted ingress. Verify the Final profile and separate UAT and Research Pilot routes. Configure and verify eligible staff destinations in the final directory, enable the email and SMTP gates, then close the verification/smoke gate. Run `final exec -T api php artisan telenapas:drain-synthetic-notifications` from the operator-owned scheduled job with an exclusive host lock. Verify worker readiness and recipient coverage before opening Final patient ingress and cutting over Cloudflare and Nginx. Monitor missing recipients, failures, uncertain outcomes and acknowledgement independently. WhatsApp outbound and FCM remain off.

Rollback pauses final ingress and dispatch, disables collection, and restores the previous reviewed Nginx and app artifacts. Keep all Final database volumes. Restore a backup onto a separate instance, reconcile post-backup transactions, and re-pin its UUID before any authorized cutover. Do not route a Final APK to UAT or downgrade a signed APK by deleting device data.

## Physical Final APK checks

Compare its package, signer and versionCode with the distribution inventory. On physical Android, use isolated Final fixtures to verify the solid-blue buttons, Q01–Q08 labels and order, optional answers, Q04 for both respondents, VAS boundaries, offline receipt reconciliation, reassigned contacts, and the Day 30 inbox, local trigger and deep link. Confirm repeat opens do not duplicate the notification and that the copy carries no UAT label. Verify neutral Yellow/Red mail and recipient filtering with authorized test inboxes. Record screenshot evidence, device model, Android version, build ID and APK hash.
