# Setelah PR #33 — Deployment dan UAT sintetis TeleNapas

Panduan ini untuk operator Ubuntu VM. Commit yang operator laporkan aktif adalah `acc2001`, dan target rollout source adalah merge PR #33 `1b155c4`. Basis review `c3229e7` setara dengan target untuk source aplikasi dan Compose. Jangan mengganti target rollout dengan tip main saat menjalankan panduan. [PR #33](https://github.com/singgihk2009/pleural-telemonitoring/pull/33) · [CI](https://github.com/singgihk2009/pleural-telemonitoring/actions/runs/46734616943)

Baseline operator: API langsung dan HTTPS publik HTTP 200 dengan profil sintetis, migrasi 01–13 sudah diterapkan, 14–16 pending, V2 nonaktif, 0 penugasan, 2 assessment dan 16 jawaban gejala. Ulangi pemeriksaan saat maintenance. Jika jumlah berubah sejak laporan, catat dan rekonsiliasi sebelum deployment. Snapshot maintenance menjadi pembanding sebelum dan sesudah migrasi, sebelum membuat fixture baru.

**Urutan wajib karena `apps/api` di-bind mount ke `/app`:** tutup trafik dan jeda worker → stop API → backup dan verifikasi restore → checkout `1b155c4` → pemeriksaan dan migrasi melalui container sekali jalan → validasi schema dan histori → start API dengan gate V2 → smoke. Sepanjang pergantian source dan migrasi, API lama, scheduler, dan otomasi restart harus tetap berhenti.

## 1. Checklist sebelum perubahan

- [ ] Path `/home/vmsintaraniapp/telenapas-release-20261201` adalah checkout rilis sintetis dengan working tree bersih. Catat SHA dan image API aktif, proyek Compose, manifest/overlay yang dipakai, volume, lokasi artefak dashboard, serta jalur pemulihan. Untuk arsip tanpa Git atau bind mount berbeda, siapkan staged release terpisah melalui mekanisme host sebelum memakai prosedur ini.
- [ ] Target API `telenapas-synthetic-uat-api-1`, proyek Compose `telenapas-synthetic-uat`, container `telenapas-synthetic-uat-mysql-1`, MySQL 8.4 dengan schema persis `telenapas_synthetic_uat_test`. Cocokkan UUID instance dan volume dengan inventaris DBA. APP_KEY, akun, storage, volume dan backup khusus UAT. Jangan membuka koneksi ke `telenapas_research`, memeriksa secret Research Pilot, atau menjalankan Compose dari proyek lain.
- [ ] Hostname `uat-telenapas.sintaraniapp.net` memetakan ke vhost UAT dan API loopback pada port 18026. Verifikasi config Nginx/Tunnel yang terpasang dan document root dashboard. Pertahankan TLS dan routing yang ada. Hentikan jika origin atau vhost berbagi runtime penelitian.
- [ ] Akses Docker, ruang backup, native MySQL dump/restore, akun migrasi berizin trigger, Node dan pnpm sesuai repo, serta jendela perawatan tersedia. Jadwalkan pause traffic dan worker UAT. Siapkan restore terpisah dan catat checksum.
- [ ] Sepakati SHA APK, versionCode upgrade, akun EAS dan pengelola signing. Perangkat pengujian mempunyai APK sintetis dan akun uji. Nomor nyata serta token Cloud tidak dibutuhkan.

### Isi variabel operator

Simpan file env/override, backup dan manifest evidence di luar Git, dengan izin terbatas. Gunakan file env yang **sudah dipakai stack ini**. Jangan mengganti APP_KEY atau password volume MySQL yang ada. Apabila stack memakai overlay tambahan, masukkan overlay yang sudah diverifikasi pada array dalam urutan aslinya sebelum override keselamatan berikut.

```bash
set -euo pipefail
umask 077
RELEASE=/home/vmsintaraniapp/telenapas-release-20261201
PROJECT=telenapas-synthetic-uat
API_CONTAINER=telenapas-synthetic-uat-api-1
MYSQL_CONTAINER=telenapas-synthetic-uat-mysql-1
UAT_COMPOSE_FILE="$RELEASE/compose.synthetic-uat.yaml"
DB=telenapas_synthetic_uat_test
BASE=https://uat-telenapas.sintaraniapp.net
LOOPBACK=http://127.0.0.1:18026
REVIEW_SHA=c3229e7370b103d638f823177f721e39f7f4936e
DEPLOYED_REF=acc2001
TARGET_REF=1b155c4
# Isi path overlay existing pada array berikut, sesuai urutan aktual.
UAT_OVERLAYS=()
# Isi dengan file konfigurasi UAT lainnya yang diperiksa, bila ada.
UAT_EXTRA_CONFIG_FILES=()
: "${UAT_ENV_FILE:?Isi path file env privat yang sudah dipakai stack UAT}"
: "${UAT_BACKUP_DIR:?Isi direktori backup UAT privat milik operator}"
: "${UAT_EXPECTED_MYSQL_UUID:?Isi UUID instance UAT dari inventaris DBA}"
: "${UAT_DASHBOARD_DIST:?Isi path dist yang aktif di vhost UAT}"
: "${UAT_VHOST_FILE:?Isi path konfigurasi vhost UAT yang aktif}"
test -r "$UAT_ENV_FILE"
test -r "$UAT_VHOST_FILE"
test -s "$UAT_DASHBOARD_DIST/index.html"
test -d "$UAT_BACKUP_DIR"
cd "$RELEASE"
test -z "$(git status --porcelain)"
git fetch origin main
APPROVED_SHA=$(git rev-parse "$TARGET_REF^{commit}")
git merge-base --is-ancestor "$APPROVED_SHA" origin/main
git fetch origin refs/pull/33/head
test "$(git rev-parse FETCH_HEAD)" = "$REVIEW_SHA"
git diff --exit-code "$REVIEW_SHA" "$APPROVED_SHA" -- \
  apps/api apps/dashboard apps/mobile compose.synthetic-uat.yaml pnpm-lock.yaml scripts/synthetic-uat.py
PREVIOUS_SHA=$(git rev-parse "$DEPLOYED_REF^{commit}")
test "$(git rev-parse HEAD)" = "$PREVIOUS_SHA"
docker inspect --format '{{index .Config.Labels "com.docker.compose.project"}}' "$API_CONTAINER" | grep -Fx "$PROJECT"
docker inspect --format '{{index .Config.Labels "com.docker.compose.service"}}' "$API_CONTAINER" | grep -Fx api
PREVIOUS_API_IMAGE=$(docker inspect --format '{{.Image}}' "$API_CONTAINER")
docker port "$API_CONTAINER" 8000/tcp | grep -Fx '127.0.0.1:18026'
mount_path=$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/app"}}{{.Source}}{{end}}{{end}}' "$API_CONTAINER")
test "$mount_path" = "$(realpath -e "$RELEASE/apps/api")"
docker inspect --format '{{range .Mounts}}{{println .Source .Destination}}{{end}}' "$API_CONTAINER"
```

Pastikan bind mount `/app` menunjuk tepat ke `$RELEASE/apps/api`; catat SHA dan image di manifest privat. Bila diff review menunjukkan perubahan, hentikan dan review perubahan itu, lalu sesuaikan manifest rilis. Jangan membuang perubahan lokal untuk memaksa deploy.

```bash
SAFETY_FILE=$(mktemp "$UAT_BACKUP_DIR/compose-safety.XXXXXX.yaml")
cat >"$SAFETY_FILE" <<'YAML'
services:
  api:
    environment:
      DB_URL: ""
      TELENAPAS_RESEARCH_PILOT: "false"
      TELENAPAS_RESEARCH_EXPORT: "false"
      WHATSAPP_ENABLED: "false"
      WHATSAPP_WEBHOOK_ENABLED: "false"
      WHATSAPP_ACCESS_TOKEN: ""
      WHATSAPP_APP_SECRET: ""
      WHATSAPP_WEBHOOK_VERIFY_TOKEN: ""
      TELENAPAS_RIJAL_PHONE: ""
      TELENAPAS_ARI_PHONE: ""
YAML
uat=(docker compose --project-directory "$RELEASE" --project-name "$PROJECT" \
  --env-file "$UAT_ENV_FILE" -f "$UAT_COMPOSE_FILE")
for overlay in "${UAT_OVERLAYS[@]}"; do uat+=(-f "$overlay"); done
uat+=(-f "$SAFETY_FILE")
"${uat[@]}" config --quiet
"${uat[@]}" ps
test "$("${uat[@]}" ps -q api)" = "$(docker inspect --format '{{.Id}}' "$API_CONTAINER")"
test "$("${uat[@]}" ps -q mysql)" = "$(docker inspect --format '{{.Id}}' "$MYSQL_CONTAINER")"
"${uat[@]}" exec -T api php -r 'exit(getenv("APP_ENV") === "uat" ? 0 : 1);'
curl -fsS "$LOOPBACK/api/v1/synthetic-uat/profile" | jq -e '.profile == "TELENAPAS_SYNTHETIC_UAT"'

uat_sql() {
  "${uat[@]}" exec -T mysql sh -ec 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$@"' sh "$@"
}
identity=$(uat_sql -N "$DB" -e 'SELECT CONCAT(DATABASE(), "|", @@server_uuid);')
test "$identity" = "$DB|$UAT_EXPECTED_MYSQL_UUID"
uat_sql -N "$DB" -e 'SELECT VERSION(); SELECT migration FROM migrations ORDER BY id;'
test "$(uat_sql -N "$DB" -e 'SELECT COUNT(*) FROM migrations;')" = 13

history_counts_sql="SELECT 'assignments', COUNT(*) FROM participant_assignments;
SELECT 'assessments', COUNT(*) FROM entri_harian;
SELECT 'symptom_answers', COUNT(*) FROM jawaban_gejala;"
uat_sql -N "$DB" -e "$history_counts_sql"
assert_api_stopped() {
  local status
  status=$(docker inspect --format '{{.State.Status}}' "$API_CONTAINER") || return 1
  [[ "$status" == exited || "$status" == created ]]
}
curl -fsS "$BASE/api/v1/synthetic-uat/profile" | jq -e '.profile == "TELENAPAS_SYNTHETIC_UAT"'
```

Periksa tidak ada credential atau hook produksi pada overlay lain. Untuk perintah di bawah, jaga shell tetap privat dan hindari `set -x` serta `docker compose config` tanpa `--quiet`. Perintah `uat_sql` memakai kredensial migrasi yang sudah ada di container MySQL khusus UAT. Bila administrator menyediakan akun migrator khusus, gunakan akun itu dengan cakupan setara alih-alih akun root database.

## 2. Audit migrasi dan rehearsal backup

| Migrasi | Perubahan dan dependensi | Pemeriksaan |
| --- | --- | --- |
| 14 · `create_synthetic_whatsapp_outbox` | Membuat `synthetic_v2_repeat_schedules` dan `synthetic_v2_contacts`, masing-masing satu per kasus dengan FK ke `synthetic_monitoring_cases` (12) dan `pengguna` (1). Membuat trigger UPDATE/DELETE penolak mutasi untuk kedua tabel. Membuat `synthetic_whatsapp_outbox` dengan FK ke kasus dan staf, unique kasus + digest tujuan, unique provider ID, serta indeks status/waktu retry. | MySQL 8.4 dan akun DDL dengan izin trigger yang sesuai kebijakan binary logging. Periksa keempat trigger dan constraints. |
| 15 · `create_synthetic_whatsapp_recipients` | Membuat tabel konfigurasi staf ber-FK ke `pengguna`, satu per staf, unique digest nomor, ciphertext dan izin level. | Pertahankan APP_KEY UAT yang sama untuk membuka nomor uji yang terenkripsi. Nomor utuh tidak muncul pada respons index. |
| 16 · `add_synthetic_whatsapp_provider_timestamp` | Menambah kolom UTC nullable `provider_status_at` pada tabel outbox migrasi 14. | Tabel outbox harus tersedia sebelum 16. Tidak ada backfill historis. |

Migrasi 14–16 tidak mengganti assessment, data klinis lama, atau aturan publikasi. DDL MySQL dapat commit parsial jika satu statement gagal. Bila ada tabel/trigger baru tetapi baris migrasi belum tercatat, hentikan aktivasi dan minta DBA merekonsiliasi artefak parsial dari backup dan metadata. Jangan menjalankan migrasi ulang secara buta. Skrip `down()` sengaja menolak menghapus bukti yang sudah dipakai.

### Maintenance window dan backup non-destruktif

Aktifkan maintenance hanya pada vhost/tunnel UAT. Jeda penulisan, scheduler, drain mock, job Compose dan otomasi yang dapat menyalakan ulang API. Verifikasi traffic eksternal tidak dapat mengakses aplikasi selama maintenance. Catat operator, waktu mulai dan kriteria pembukaan kembali. Setelah API berhenti, pastikan tidak ada worker lama atau container lain yang masih memakai bind mount untuk melayani request. Jangan menghentikan MySQL untuk dump. Jalankan backup sebelum pergantian SHA atau migrasi. Simpan APP_KEY dan file opsi DBA pada vault yang dikelola, terpisah dari dump.

```bash
"${uat[@]}" stop api
assert_api_stopped
DUMP_DIR=$(mktemp -d "$UAT_BACKUP_DIR/pr33-before.XXXXXX")
BACKUP="$DUMP_DIR/$DB.sql.gz"
printf '%s\n' "source=$PREVIOUS_SHA" "target=$APPROVED_SHA" "api_image=$PREVIOUS_API_IMAGE" \
  "mysql_uuid=$UAT_EXPECTED_MYSQL_UUID" >"$DUMP_DIR/release-manifest.txt"
config_files=("$UAT_ENV_FILE" "$UAT_VHOST_FILE" "$UAT_COMPOSE_FILE" "$SAFETY_FILE" "${UAT_OVERLAYS[@]}" "${UAT_EXTRA_CONFIG_FILES[@]}")
config_paths=()
for config in "${config_files[@]}"; do
  resolved=$(realpath -e "$config")
  config_paths+=("$resolved")
  printf '%s -> %s\n' "$config" "$resolved" >>"$DUMP_DIR/config-paths.txt"
done
tar -C / -czf "$DUMP_DIR/uat-config.tar.gz" -- "${config_paths[@]#/}"
tar -C "$UAT_DASHBOARD_DIST" -czf "$DUMP_DIR/uat-dashboard-dist.tar.gz" .
tar -tzf "$DUMP_DIR/uat-config.tar.gz" >/dev/null
tar -tzf "$DUMP_DIR/uat-dashboard-dist.tar.gz" | grep -E '^\./index\.html$'
sha256sum "$DUMP_DIR/uat-config.tar.gz" "$DUMP_DIR/uat-dashboard-dist.tar.gz" >"$DUMP_DIR/uat-artefacts.sha256"
sha256sum -c "$DUMP_DIR/uat-artefacts.sha256"
"${uat[@]}" exec -T mysql sh -ec 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot \
  --single-transaction --no-tablespaces --set-gtid-purged=OFF --triggers --routines --events "$1"' sh "$DB" |
  gzip -c > "$BACKUP"
test -s "$BACKUP"
gzip -t "$BACKUP"
sha256sum "$BACKUP" > "$BACKUP.sha256"
sha256sum -c "$BACKUP.sha256"
restore_counts_sql="SELECT 'migrations', COUNT(*) FROM migrations; SELECT 'participants', COUNT(*) FROM responden; $history_counts_sql"
uat_sql -N "$DB" -e "$restore_counts_sql" > "$DUMP_DIR/source-counts.txt"
uat_sql -N "$DB" -e "$history_counts_sql" > "$DUMP_DIR/history-before.txt"
```

Arsip konfigurasi memuat secret. Simpan di vault atau volume backup terenkripsi dan batasi penerima. Verifikasi juga arsip dist dengan ekstraksi ke direktori scratch. Salin backup dan checksum melalui jalur privat yang sudah diotorisasi. Jangan kirim data lewat kanal publik. Untuk latihan restore siapkan opsi MySQL privat `RESTORE_CNF`, schema kosong `RESTORE_SCHEMA`, instance lain dengan event scheduler nonaktif, dan UUID inventaris restore di `RESTORE_EXPECTED_UUID`. Validasi inventaris **sebelum** perintah restore. Sesuaikan izin `DEFINER` pemilik trigger pada instance tersebut.

```bash
test "$RESTORE_SCHEMA" != telenapas_research
test "$RESTORE_EXPECTED_UUID" != "$UAT_EXPECTED_MYSQL_UUID"
test "$(mysql --defaults-extra-file="$RESTORE_CNF" -N "$RESTORE_SCHEMA" -e 'SELECT @@server_uuid;')" = "$RESTORE_EXPECTED_UUID"
test "$(mysql --defaults-extra-file="$RESTORE_CNF" -N "$RESTORE_SCHEMA" -e 'SHOW TABLES;' | wc -l)" -eq 0
sha256sum -c "$BACKUP.sha256"
gzip -dc "$BACKUP" | mysql --defaults-extra-file="$RESTORE_CNF" "$RESTORE_SCHEMA"
mysql --defaults-extra-file="$RESTORE_CNF" -N "$RESTORE_SCHEMA" \
  -e "$restore_counts_sql" > "$DUMP_DIR/restore-counts.txt"
diff -u "$DUMP_DIR/source-counts.txt" "$DUMP_DIR/restore-counts.txt"
```

Bandingkan juga daftar migrasi, triggers, FK, dan `SHOW CREATE TABLE` khusus tabel terkait. Jalankan dry review dan migrasi 14–16 pada restore dengan runner API staged yang menunjuk khusus ke instance restore. Aplikasi HTTP Synthetic UAT mensyaratkan nama schema tetap `telenapas_synthetic_uat_test`; menjalankan smoke HTTP pada restore memerlukan nama itu **di instance restore terpisah**. PASS bila checksum, counts dan metadata cocok, dry review tidak mengubah schema, dan migrasi rehearsal berhasil. Tahan rollout bila restore belum dibuktikan.

## 3. Deploy dan smoke HTTPS

Gunakan prosedur ini setelah backup dan rehearsal disetujui, API berhenti, dan identitas UAT masih cocok. Tutup akses eksternal sejak pause hingga smoke lulus. Pertahankan direktori rilis dan volume. Gunakan Node/pnpm sesuai `.nvmrc` dan `package.json`.

```bash
assert_api_stopped
git switch --detach "$APPROVED_SHA"
test "$(git rev-parse HEAD)" = "$APPROVED_SHA"
"${uat[@]}" config --quiet
"${uat[@]}" build api
"${uat[@]}" run --rm --no-deps -T api composer install --no-interaction --prefer-dist --optimize-autoloader
"${uat[@]}" run --rm --no-deps -T api php artisan config:clear
corepack pnpm install --frozen-lockfile
VITE_API_BASE_URL="$BASE/api/v1" VITE_SYNTHETIC_MONITORING=true \
  VITE_SYNTHETIC_COMMUNICATION=true corepack pnpm build
```

Periksa artefak dashboard sebelum mengalihkan root vhost yang **sudah** dipetakan ke UAT. Jangan mengganti vhost penelitian. Pastikan `storage/framework/{views,cache,sessions}`, `storage/logs` dan `bootstrap/cache` ada dan dapat ditulis akun API yang benar. Simpan backup direktori build dashboard sebelumnya.

Jalankan review SQL dan migrasi dengan akun migrator privat. Fungsi mengambil password dari container MySQL UAT yang telah diverifikasi, hanya untuk proses Artisan satu kali. Akun runtime API tetap `synthetic_uat`. Jangan memakai `DB_URL` yang mengalihkan koneksi. Override menetapkan nilainya kosong. Pemeriksaan berikut memverifikasi koneksi Laravel yang akan dipakai migrator.

```bash
uat_migrate() {
  local DB_PASSWORD
  DB_PASSWORD=$("${uat[@]}" exec -T mysql sh -ec 'printf %s "$MYSQL_ROOT_PASSWORD"')
  DB_PASSWORD="$DB_PASSWORD" "${uat[@]}" run --rm --no-deps -T \
    -e DB_USERNAME=root -e DB_PASSWORD -e UAT_EXPECTED_MYSQL_UUID="$UAT_EXPECTED_MYSQL_UUID" api php artisan "$@"
}
test "$(uat_sql -N "$DB" -e 'SELECT CONCAT(DATABASE(), "|", @@server_uuid);')" = "$DB|$UAT_EXPECTED_MYSQL_UUID"
uat_migrate tinker --execute='
$actual = DB::selectOne("SELECT DATABASE() AS db, @@server_uuid AS instance_id");
throw_unless($actual->db === "telenapas_synthetic_uat_test"
    && $actual->instance_id === getenv("UAT_EXPECTED_MYSQL_UUID"), new RuntimeException("Wrong Laravel target"));
echo "Verified Laravel migration target\n";
' | grep -Fx 'Verified Laravel migration target'
uat_migrate migrate:status
uat_migrate migrate --pretend --force | tee "$DUMP_DIR/migration-pretend.txt"
test "$(uat_sql -N "$DB" -e 'SELECT COUNT(*) FROM migrations;')" = 13
assert_api_stopped
```

Tinjau output sebelum perintah berikut. `run --rm --no-deps` hanya menjalankan perintah Artisan sementara. API HTTP tetap berhenti. Dari baseline 13, hanya 14–16 yang boleh tertunda. Bila berbeda, hentikan dan cocokkan manifest. SQL yang diharapkan adalah CREATE TABLE/TRIGGER dan ADD COLUMN seperti tabel audit.

```bash
assert_api_stopped
uat_migrate migrate --force
uat_migrate migrate:status
test "$(uat_sql -N "$DB" -e 'SELECT COUNT(*) FROM migrations;')" = 16
uat_sql -N "$DB" -e 'SELECT migration FROM migrations ORDER BY id DESC LIMIT 3;' > "$DUMP_DIR/migrations-applied.txt"
printf '%s\n' 2026_12_02_000016_add_synthetic_whatsapp_provider_timestamp \
  2026_12_02_000015_create_synthetic_whatsapp_recipients \
  2026_12_02_000014_create_synthetic_whatsapp_outbox | diff -u - "$DUMP_DIR/migrations-applied.txt"
uat_sql -N "$DB" -e "$history_counts_sql" > "$DUMP_DIR/history-after.txt"
diff -u "$DUMP_DIR/history-before.txt" "$DUMP_DIR/history-after.txt"
uat_sql "$DB" -e "SHOW CREATE TABLE synthetic_whatsapp_outbox; SHOW CREATE TABLE synthetic_whatsapp_recipients;"
uat_sql "$DB" -e "SELECT EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE IN ('synthetic_v2_contacts','synthetic_v2_repeat_schedules') ORDER BY 1,3;"
test "$(uat_sql -N "$DB" -e "SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE IN ('synthetic_v2_contacts','synthetic_v2_repeat_schedules');")" = 4
assert_api_stopped
UAT_MONITORING_ENABLED=true UAT_CLINICAL_V2_ENABLED=true \
  UAT_COMMUNICATION_ENABLED=true UAT_WHATSAPP_FAIL=false UAT_WHATSAPP_RECIPIENTS='[]' \
  "${uat[@]}" up -d --no-deps --force-recreate --wait api
"${uat[@]}" ps api mysql
curl -fsS "$LOOPBACK/api/v1/synthetic-uat/profile" | jq -e '.profile == "TELENAPAS_SYNTHETIC_UAT" and .health_itues == true'
curl -fsS "$LOOPBACK/api/v1/health" | jq -e '.database == "connected"'
curl -fsS "$BASE/api/v1/synthetic-uat/profile" | jq -e '.profile == "TELENAPAS_SYNTHETIC_UAT" and .health_itues == true'
curl -fsS "$BASE/" -o /dev/null
test "$(curl -sS -o /dev/null -w '%{http_code}' "$BASE/api/v1/webhooks/whatsapp")" = 404
test "$(curl -sS -o /dev/null -w '%{http_code}' -H 'X-TeleNapas-Mode: research-pilot' "$BASE/api/v1/research-pilot/profile")" = 503
```

Jika Nginx konfigurasi berubah, validasi dengan `sudo nginx -t` lalu reload hanya unit yang terverifikasi. Verifikasi dashboard baru di hostname UAT dan masuk memakai akun sintetis. Flag di perintah `up` hanya berlaku pada invocation tersebut. Simpan nilainya di konfigurasi privat servis UAT untuk restart berikutnya. Jangan mengaktifkan callback/provider Cloud API di stack ini.

## 4. Akun, penugasan, dan katalog delapan butir

`scripts/synthetic-uat.py` memakai loopback `http://127.0.0.1:18026/api/v1`. Biarkan default ini dari VM. Pilihan HTTPS `--api-base` yang lain pada alat tersebut menunjuk profil lama dan tidak diperlukan. Ambil kredensial sintetis dari vault. Hanya buat file baru jika belum ada akun peneliti tetap, atau provisioning akan menolak password yang berbeda.

```bash
: "${UAT_ACCOUNTS:?Isi path file akun privat mode 0600}"
# Hanya untuk stack baru tanpa akun peneliti tetap:
# python3 scripts/synthetic-uat.py --credentials "$UAT_ACCOUNTS" --generate-credentials
python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["researcher_password"])' "$UAT_ACCOUNTS" |
  "${uat[@]}" exec -T api php artisan telenapas:provision-synthetic-researcher
# Siapkan cohort perangkat, tanpa mengirim assessment:
python3 scripts/synthetic-uat.py --credentials "$UAT_ACCOUNTS" --cohort F4A --include-control
# Hanya setelah peneliti meninjau mirror sintetis dan secara eksplisit menyetujui publikasi:
python3 scripts/synthetic-uat.py --credentials "$UAT_ACCOUNTS" --cohort F4A --include-control --publish --confirm-publication
```

Peneliti tetap `synthetic-uat-researcher@example.invalid`. Script menggunakan API publikasi, CAS dan konfirmasi eksplisit. Periksa hasil **setelah batas efektif**. Pada status pasien yang eligible harus ada delapan kode `SYNTHETIC_UAT_Q01`–`SYNTHETIC_UAT_Q08` dalam urutan tersebut, semuanya `required=false`, dan Q02 memiliki `Tidak / Ringan-sedang / Hebat`. Q04 dan Q07 tampil sesuai kontrak lama. Guard V2 juga memeriksa katalog saat memilih instrumen aktif. Mirror script berakhir pada pergantian WIB, sehingga cohort dan versi perlu diperiksa pada hari pengujian. Jangan mempublikasikan kandidat klinis. Jangan gunakan opsi `--smoke` pada cohort yang akan dipakai memeriksa F4 fisik.

Buat perawat uji memakai `"${uat[@]}" exec api php artisan telenapas:create-staff`, pilih `PERAWAT_PEMANTAU`, pakai alamat seperti `f4-nurse@example.invalid` dan secret privat. Siapkan perawat kedua tanpa penugasan, dan penilai tersamar untuk uji penolakan. Gunakan akun peneliti yang berwenang untuk menu recipient dan penanganan case dashboard. Perawat mendapat akses histori sesuai penugasan dan dapat menjadi penerima mock. Pengaturan dan aksi monitoring V2 pada implementasi ini tetap researcher-only.

### Penugasan perawat oleh operator berwenang

PR #33 belum punya UI penugasan. Setelah operator menyetujui cohort yang ditugaskan, gunakan helper di bawah dari stack yang sudah divalidasi. Helper menolak schema, peserta, dan akun yang tidak sintetis, serta tidak menghapus histori. Jika sudah ada penugasan aktif, helper melaporkannya tanpa mengubah jadwal.

```bash
: "${UAT_NURSE_EMAIL:?Alamat uji example.invalid}"
: "${UAT_PARTICIPANT_CODE:?Kode peserta sintetis dari proses bootstrap}"
"${uat[@]}" exec -T -e UAT_ASSIGN_NURSE="$UAT_NURSE_EMAIL" -e UAT_ASSIGN_CODE="$UAT_PARTICIPANT_CODE" api php artisan tinker --execute='
$guard = \App\Assessment\SyntheticUatPublication::isIsolated();
throw_unless($guard && DB::selectOne("SELECT DATABASE() AS name")->name === "telenapas_synthetic_uat_test", new RuntimeException("Wrong UAT instance"));
$email = getenv("UAT_ASSIGN_NURSE");
throw_unless(is_string($email) && str_ends_with($email, "@example.invalid"), new RuntimeException("Use the synthetic nurse"));
DB::transaction(function () use ($email) {
    $participant = \App\Models\Participant::where("kode", getenv("UAT_ASSIGN_CODE"))->lockForUpdate()->firstOrFail();
    $nurse = \App\Models\StaffUser::where("email", $email)->lockForUpdate()->firstOrFail();
    throw_unless(\App\Monitoring\SyntheticMonitoring::isSynthetic($participant) && $participant->status === "AKTIF"
        && $nurse->status === "AKTIF" && $nurse->roleCodes() === ["PERAWAT_PEMANTAU"], new RuntimeException("Synthetic active intervention and monitoring nurse required"));
    $at = \Carbon\CarbonImmutable::now("UTC");
    $active = \App\Models\ParticipantAssignment::where("responden_id", $participant->id)
        ->where("pengguna_id", $nurse->id)->where("jenis", "PEMANTAU")->where("mulai_pada", "<=", $at)
        ->where(fn ($q) => $q->whereNull("berakhir_pada")->orWhere("berakhir_pada", ">", $at))->exists();
    if ($active) {
        echo "Active assignment already exists.\n";
        return;
    }
    $assignment = \App\Models\ParticipantAssignment::create(["responden_id" => $participant->id, "pengguna_id" => $nurse->id,
        "jenis" => "PEMANTAU", "mulai_pada" => $at, "berakhir_pada" => $at->addDays(2)]);
    \App\Models\AuditLog::create(["actor_id" => null, "aksi" => "synthetic_monitoring.assignment_created",
        "entity_type" => "participant_assignment", "entity_id" => (string) $assignment->id, "terjadi_pada" => $at,
        "metadata_redacted" => ["outcome_code" => "SYNTHETIC_UAT_CONSOLE"]]);
    echo "Synthetic assignment recorded.\n";
});'
```

Di dashboard **Monitoring simulasi UAT → Pengaturan penerima WhatsApp**, pilih akun, gunakan nomor fiktif berbeda untuk setiap penerima dari `+12025550100`–`+12025550199`, centang aktif, verifikasi simulasi, persetujuan simulasi, KUNING dan MERAH. Respons daftar hanya menampilkan nomor tersamar. Gunakan fixture config kosong agar hasil uji deactivation tidak tertutupi oleh akun konfigurasi yang lain. Pengiriman memeriksa ulang status akun, peran, pembutaan, penugasan, level dan consent saat drain. Gunakan cohort independen untuk uji tanpa penerima.

## 5. UAT pasien, perawat dan peneliti

Gunakan peserta berbeda atau hari baru karena satu Harian per peserta per hari WIB. Catat cohort, SHA API/dashboard, APK build ID dan SHA256, perangkat/Android, tanggal WIB, assessment UUID, case ID dan hasil. Jangan simpan PIN, token, nomor utuh atau konfigurasi environment pada evidence.

| Peran dan skenario | PASS | FAIL |
| --- | --- | --- |
| Pasien · VAS awal dan opsi | Lanjut mati sebelum memilih VAS. Nilai 0 valid. Bisa kirim delapan jawaban kosong, sebagian, atau penuh. Tidak diisi tidak berubah menjadi Tidak. | Nilai terpilih tanpa aksi, pertanyaan wajib, jawaban hilang disubstitusi, atau opsi dari versi lain diterima. |
| Pasien + peneliti · Hijau 0/39 | Setelah receipt, F4 hijau tampil. Satu case V2 level HIJAU dan nol baris outbox. | Ada delivery atau status sukses mendahului receipt. |
| Pasien + peneliti · Kuning 40/60/61/69 | F4 kuning dan case dashboard tampil. Tepat satu outbox `PENDING` per nomor unik yang berwenang. Jadwal VAS ulang kosong sampai peneliti menetapkan waktu manual WIB. | Outbox ganda, klasifikasi berdasarkan gejala/baseline, atau VAS ulang otomatis. |
| Pasien + peneliti · Merah 70/100 | F4 merah langsung setelah receipt tanpa menunggu drain, prioritas dashboard dan target 30 menit dari waktu evaluasi, termasuk di luar jam pemantauan. Tombol 119 memunculkan dialog/dialer hanya setelah tindakan eksplisit. Berhenti sebelum menekan Panggil. | Modal hilang otomatis, menunggu provider, panggilan otomatis atau target ditunda oleh jam kuning. |
| Pasien · offline/restart | Mode pesawat sebelum kirim menampilkan pending dengan akses bantuan. Reconnect dan ulang UUID yang sama. Satu assessment, satu case dan jumlah baris outbox tidak bertambah. Uji timeout setelah commit lewat runner terkontrol. | Terkirim sebelum bukti server, alert warna dari nilai lokal, reassign tanggal/versi, atau baris ganda. |
| Perawat · scope penugasan | Perawat aktif terdaftar dengan penugasan valid menerima baris mock untuk pasien yang ditugaskan dan dapat membaca histori sesuai scope. Perawat lain dan penilai tersamar ditolak pada fitur yang tidak berwenang. Perawat tidak mendapatkan izin aksi researcher-only. | Pengiriman atau akses melintasi peserta/role, nomor utuh bocor, atau pemberian role tambahan untuk melewati gate. |
| Peneliti · unassigned, duplicate | Matikan semua penerima yang berwenang sebelum submission baru. Case kuning/merah tetap terlihat dengan “Tidak ada penerima berwenang” dan nol outbox. Ulang dengan satu nomor terdaftar dua kali. Dashboard harus menolak duplikat antar akun, dan fixture duplikat tidak menghasilkan baris tambahan. | Case hilang atau peran/nomor yang sama membuat delivery ganda. |
| Peneliti · kegagalan/backoff | Simulasikan kegagalan dan proses mock. Outbox menjadi FAILED, attempts bertambah satu dan retry dijadwalkan. Ulang sebelum waktunya, attempts tetap. Pulihkan mock setelah due dan periksa satu baris berubah ke SENT. | Case/F4 tertahan oleh kegagalan, attempt naik sebelum due, atau baris baru dibuat. |
| Peneliti · kontak, repeat dan isolasi | Ack tidak mengisi waktu kontak. Aksi kontak eksplisit mencatat waktu terpisah. VAS ulang kuning harus diawali jadwal manual dan tidak membuat Harian tambahan. Callback HTTPS publik dan mode Research Pilot pada host UAT tetap ditolak. | Ack dianggap kontak, VAS ulang ikut diklasifikasikan sebagai Harian, provider nyata atau Research Pilot aktif pada host UAT. |

Cek outbox dan case menggunakan koneksi yang **sudah** divalidasi. Filter hanya cohort yang dibuat untuk rehearsal. Contoh `F4A` berikut dapat menampilkan lebih dari satu tanggal cohort bila dipakai berulang, jadi pilih tanggal yang tepat di evidence.

```bash
uat_sql "$DB" <<'SQL'
SELECT p.kode, c.id, c.level, c.instrument_version, c.created_at,
       o.recipient_id, o.status, o.attempts, o.next_attempt_at
FROM synthetic_monitoring_cases c
JOIN responden p ON p.id = c.participant_id
LEFT JOIN synthetic_whatsapp_outbox o ON o.case_id = c.id
WHERE p.kode LIKE 'SYN-UAT-F4A-%' AND c.rule_version = 'CLINICAL-VAS-V2'
ORDER BY c.created_at, c.id, o.recipient_id;
SQL
"${uat[@]}" exec -T api php artisan telenapas:drain-synthetic-whatsapp
```

Untuk failure drill, jeda drain terjadwal. Recreate API sintetis terlebih dahulu dengan semua flag bagian 3 dan `UAT_WHATSAPP_FAIL=true`. Kirim assessment baru, drain, periksa FAILED/attempts/`next_attempt_at`, lalu drain lagi sebelum due. Recreate dengan `UAT_WHATSAPP_FAIL=false` dan flag yang sama, tunggu due UTC, lalu drain dan ulangi satu kali untuk memeriksa idempotensi. Batas retry lima percobaan, mulai 30 detik. Hindari pengujian mendekati batas WIB atau saat operator lain memakai cohort.

**SENT pada provider mock adalah hasil simulasi lokal. Tidak ada WhatsApp sungguhan yang terkirim.** Bahkan status delivery provider asli tidak membuktikan staf sudah menghubungi pasien. Waktu kontak dicatat tersendiri. Timer kuning belum aktif karena jam pemantauan belum disahkan.

## 6. APK sintetis dan evidence F4

Gunakan clone yang bersih pada SHA rilis yang dipakai API dan dashboard. Verifikasi profile dengan konfigurasi lokal. Profile `synthetic-uat` memakai package `id.telenapas.patient.synthetic.uat`, proyek EAS yang sudah ada, remote signing, APK internal, dan URL sintetis.

```bash
cd "$RELEASE/apps/mobile"
APP_VARIANT=synthetic-uat EXPO_PUBLIC_SYNTHETIC_UAT=remote \
  EXPO_PUBLIC_API_BASE_URL=https://uat-telenapas.sintaraniapp.net/api/v1 \
  corepack pnpm exec expo config --type public
# Hanya oleh operator yang berizin memakai akun EAS dan kuota build:
npx --yes eas-cli@latest build --platform android --profile synthetic-uat --non-interactive --wait
```

Sebelum build berizin, periksa archive staging, env `preview`, package dan signer. Remote env hanya boleh membawa konfigurasi publik aplikasi. Pastikan `versionCode` tidak lebih rendah dari APK terpasang, dan tetapkan angka lebih tinggi untuk rilis upgrade. Jangan mengganti signing key atau uninstall perangkat yang masih punya draft. Sesudah EAS mengembalikan build, download secara privat dan jalankan:

```bash
sha256sum "$APK"
apksigner verify --print-certs "$APK"
test "$(apkanalyzer manifest application-id "$APK")" = id.telenapas.patient.synthetic.uat
apkanalyzer manifest version-code "$APK"
adb devices -l
adb install -r "$APK"
```

Pada Android fisik, catat hasil per skenario dari tabel. Cocokkan screenshot peneliti dengan header hijau/kuning, ikon centang/tanda seru, tombol Selesai dan bantuan, serta merah layar penuh dan CTA 119. Periksa ukuran teks besar, scroll, kembali, resume, dan pending. Label SIMULASI UAT dan redaksi hijau netral adalah perbedaan yang disengaja. Bukti pembanding berikut berasal dari komponen yang dirender di Chromium dengan data sintetis:

[Hijau](screenshots/pr33/hijau.png) · [Kuning](screenshots/pr33/kuning.png) · [Merah](screenshots/pr33/merah.png) · [Merah teks 2×](screenshots/pr33/merah-teks-2x.png) · [Offline pending](screenshots/pr33/pending.png)

## 7. Rollback non-destruktif

Hentikan akses eksternal dan drain/scheduler. Nonaktifkan V2, monitoring dan komunikasi pada konfigurasi privat untuk rollout yang gagal. Pertahankan override yang mematikan WhatsApp Cloud dan Research Pilot.

```bash
"${uat[@]}" stop api
assert_api_stopped
sha256sum -c "$DUMP_DIR/uat-artefacts.sha256"
ROLLBACK_DIST=$(mktemp -d "$UAT_BACKUP_DIR/pr33-rollback-dist.XXXXXX")
tar -xzf "$DUMP_DIR/uat-dashboard-dist.tar.gz" -C "$ROLLBACK_DIST"
test -s "$ROLLBACK_DIST/index.html"
test -z "$(git status --porcelain)"
git switch --detach "$PREVIOUS_SHA"
test "$(git rev-parse HEAD)" = "$PREVIOUS_SHA"
"${uat[@]}" build api
"${uat[@]}" run --rm --no-deps -T api php artisan config:clear
UAT_MONITORING_ENABLED=false UAT_CLINICAL_V2_ENABLED=false UAT_COMMUNICATION_ENABLED=false \
  "${uat[@]}" up -d --no-deps --force-recreate --wait api
curl -fsS "$LOOPBACK/api/v1/health"
```

Arahkan vhost UAT ke artefak dashboard yang diverifikasi di `$ROLLBACK_DIST` melalui mekanisme host. Bila konfigurasi berubah, pulihkan hanya file UAT yang sesuai dari arsip privat setelah memeriksa path dan izin, lalu uji `nginx -t` sebelum reload. Pertahankan APP_KEY, volume, dan guard keselamatan. Validasi smoke dan autentikasi lagi sebelum membuka akses. Biarkan schema maju bila SHA lama kompatibel dan jaga outbox yang tertahan untuk review. Jangan gunakan `migrate:rollback`, `migrate:fresh`, `down -v`, truncate atau restore langsung di atas data aktif. Jika schema tidak kompatibel, tetap tutup traffic, minta DBA menyiapkan restore ke instance terpisah, dan rekonsiliasi assessment, outbox, timestamp dan audit setelah backup sebelum cutover. Jangan mengarahkan APK sintetis ke server penelitian.

## 8. Pekerjaan WhatsApp Cloud API nyata

- Sahkan nomor, consent, cakupan izin staf, template Meta `telenapas_alert_yellow` dan `telenapas_alert_red`, dashboard URL yang perlu autentikasi, serta pengelolaan secret dan redaksi log.
- Tetapkan kontrak pengiriman dan deduplikasi provider, respons tidak pasti setelah timeout, DLQ/manual retry, pencabutan consent, dan audit delivery. Hubungkan adapter ke worker terpisah hanya setelah review, pertama kali pada akun dan nomor uji yang diizinkan.
- Verifikasi POST live dan callback Meta untuk kasus signed/invalid, duplikat, out-of-order, delivered/read, serta fallback alert dashboard saat provider gagal. Konfirmasi retensi, rotasi secret dan perlindungan callback. Mode mock tetap terpisah.
- Sahkan SOP jam kuning, pergantian petugas, target dan bukti kontak, jadwal ulang, redaksi/tips hijau dan perilaku emergency ketika offline. Research Pilot tetap menggunakan gate terpisah dengan pengiriman nyata dan V2 tertutup sampai review dan otorisasi operasional yang eksplisit.

## 9. Bukti persiapan dan status gerbang

| Pemeriksaan | Hasil aktual |
| --- | --- |
| SHA dan CI | PASS. Diff file aplikasi, Compose, lockfile dan bootstrap antara commit review dan merge PR #33 kosong. CI GitHub pada commit review berhasil. |
| Backup/rehearsal lokal | PASS pada MySQL 8.4.13 disposable. Skema kosong dengan migrasi 1–13 didump dan checksum cocok. Restore mempertahankan jumlah migrasi dan trigger. Dry review tidak mengubah jumlah migrasi. Pada salinan, migrasi 14–16 menambah empat tabel, empat trigger imutabilitas baru dan kolom `provider_status_at`. Sumber latihan tetap di migrasi 13. Ini bukti rehearsal lokal, bukan validasi dump VM. |
| Clinical Rule V2 dan mock | PASS. Suite terfokus pada MySQL disposable mencatat 15 tes dan 97 assertion. Check tambahan dengan fixture transaksional tanpa penerima mempertahankan case MERAH dan menghasilkan nol baris delivery. Tidak ada permintaan Cloud nyata. |
| EAS/Expo | PASS untuk resolusi konfigurasi lokal dan pengaturan internal APK, remote signing, package serta endpoint. Build berbayar dan sertifikat APK belum diperiksa. |
| Pemeriksaan panduan publikasi | PASS. Sintaks Bash, resolusi overlay Compose, urutan stop/switch/migrate/start, dan kelima tautan screenshot diperiksa secara lokal. |
| Bukti F4 | Tersedia lima artefak browser sintetis hasil PR #33. Perbandingan terhadap APK pada perangkat Android fisik masih NOT VERIFIED. |
| VM target, backup live dan smoke HTTPS | Baseline dari operator: HTTP 200 pada API langsung dan HTTPS dengan profil yang benar di acc2001. Smoke pascadeploy, backup VM dan uji perangkat tetap NOT VERIFIED. Pada pengecekan sebelumnya dari workspace, permintaan HTTPS read-only mengembalikan HTTP 403. Tidak ada koneksi DBA atau SSH ke VM. |

Tahan aktivasi bila gerbang VM, backup/restore dan otorisasi rilis belum lulus. Setelah rollout sintetis disetujui, isi bukti perangkat untuk tiap baris UAT sebelum menyatakan F4 siap didemonstrasikan.
