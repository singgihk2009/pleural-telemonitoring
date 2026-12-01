# Runbook pilot penelitian

Target `/var/www/telenapas`, `https://telenapas.sintaraniapp.net`, dan API `/api/v1`. Jalankan dari VM hanya setelah checklist menyatakan GO. Periksa SHA main yang disetujui, Nginx dan PHP-FPM 8.4, vhost, tunnel, sertifikat TLS, akun runner dan path rilis aktif. Repository tidak menetapkan service unit VM. Gunakan nama unit yang ditemukan di host. Jangan mengubah domain atau runtime sintetis untuk mengalihkan data.

1. DBA menyiapkan schema MySQL 8.4 kosong `telenapas_research` pada instance pilot tersendiri dan akun runtime tanpa akses ke schema UAT. Buat akun migrasi terpisah dengan akses DDL yang diperlukan. Pisahkan APP_KEY, rahasia staf, storage, cache dan backups. Jangan restore dump sintetis atau mengimpor peserta. Simpan seluruh secret di luar Git. Konfirmasi nama database melalui koneksi yang benar-benar dipakai aplikasi sebelum migrasi.
2. Stage source dari SHA yang disetujui. Gunakan checkout baru atau mekanisme rilis atomik existing. Jalankan perintah dari root rilis staged:

   ```bash
   corepack pnpm install --frozen-lockfile
   VITE_API_BASE_URL=https://telenapas.sintaraniapp.net/api/v1 corepack pnpm build
   cd apps/api
   composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
   ```

   Jika ekspor disetujui, build dashboard dengan `VITE_RESEARCH_PILOT_EXPORT=true`. Flag dashboard sintetis harus mati. Nginx menyajikan dist dan memetakan `/api/v1/` ke `apps/api/public` melalui FPM. Hanya `storage` dan `bootstrap/cache` perlu bisa ditulis oleh worker. Buat direktori framework Laravel yang diperlukan. Hindari izin 777.
3. Pasang env privat untuk database khusus. Set `APP_ENV=research`, `APP_DEBUG=false`, `APP_URL=https://telenapas.sintaraniapp.net`, APP_KEY pilot, `DB_CONNECTION=mysql`, host dan akun pilot, `DB_DATABASE=telenapas_research`. Tetapkan semua flag berikut:

   ```dotenv
   TELENAPAS_RESEARCH_PILOT=false
   TELENAPAS_RESEARCH_EXPORT=false
   TELENAPAS_SYNTHETIC_UAT=false
   TELENAPAS_SYNTHETIC_MONITORING=false
   TELENAPAS_SYNTHETIC_COMMUNICATION=false
   TELENAPAS_HEALTH_ITUES_COLLECTION=false
   ```

   Jalankan `php artisan config:clear`, `php artisan migrate:status`, dan setelah persetujuan DBA `php artisan migrate --force` menggunakan akun migrasi. Lepas kredensial migrasi sebelum `php artisan config:cache`. Jangan reset, truncate atau menjalankan migrasi ulang secara buta. PR-31 tidak menambah migrasi.
4. Setelah sign-off, set `TELENAPAS_RESEARCH_PILOT=true`. Aktifkan `TELENAPAS_RESEARCH_EXPORT=true` hanya setelah persetujuan variabel, akses dan penerima. Bangun ulang config cache dengan akun runtime, tes `sudo nginx -t`, tes konfigurasi biner PHP-FPM yang aktif, lalu reload unit yang ditemukan. Uji TLS dan `/up`, `/api/v1/health`, `/api/v1/research-pilot/profile` dan dashboard. Profil pilot harus menampilkan `TELENAPAS_RESEARCH_PILOT`. Profil dan endpoint sintetis harus ditolak. Uji kesiapan terisolasi dengan fixture fiktif pada rehearsal terpisah. Jangan memasukkan fixture rehearsal ke database pilot live.
5. Operator membuat staf melalui `php artisan telenapas:create-staff` menggunakan secret input. Verifikasi peran, scope penugasan perawat dan aturan pembutaan. Peneliti mempublikasikan instrumen yang benar-benar disahkan melalui API CAS dan konfirmasi eksplisit. Jangan memasukkan instrumen DO-NOT-PUBLISH atau mirror UAT ke pilot.
6. Dari SHA rilis bersih, verifikasi bahwa perangkat bebas draf UAT tertunda dan pengingat UAT sudah dibatalkan. Gunakan perangkat baru untuk peserta bila tersedia. Pastikan pengelola EAS mengonfirmasi signer existing dan versionCode dari APK sebelumnya. Build hanya dengan akun berizin:

   ```bash
   cd apps/mobile
   npx --yes eas-cli@latest build --platform android --profile research-pilot --non-interactive --wait
   ```

   Profil memakai `TeleNapas Penelitian`, package `id.telenapas.patient.uat`, proyek EAS existing dan endpoint HTTPS yang disetujui. Karena APK UAT memakai package yang sama, ukur `versionCode` APK terpasang dengan `apkanalyzer manifest version-code "$PREVIOUS_APK"` dan bandingkan dengan build dengan kode tertinggi yang pernah didistribusikan untuk package tersebut. Dalam commit rilis yang ditinjau, isi `expo.android.versionCode` pada `apps/mobile/app.json` dengan kode yang lebih tinggi. EAS menggunakan `appVersionSource=local` dan profil ini tidak menaikkan kode otomatis. `versionName` saja tidak menentukan upgrade. Bandingkan SHA-256 sertifikat APK sebelumnya dan APK pilot menggunakan `apksigner verify --print-certs`. Hentikan upgrade jika signer berbeda atau masih ada draf/pengingat UAT. Jangan uninstall atau menghapus data perangkat sebagai jalan pintas.

   Sebelum build berbayar, operator EAS berizin dapat memeriksa arsip lokal dengan `npx --yes eas-cli@latest build:inspect --platform android --profile research-pilot --stage archive --output "$ARCHIVE_DIR"`. Gunakan path baru di luar repo, lalu periksa bahwa server `.env`, akun, private key dan keystore tidak masuk arsip. Jangan mencetak isi secret saat memeriksa.

   Verifikasi APK menggunakan `apksigner verify --print-certs`, `apkanalyzer` dan `sha256sum`. Uji instalasi, login, timeout, revoked PIN, Harian online/offline serta mode silang pada perangkat fisik. [Prosedur bukti APK](../pr30/device-checklist.md)
7. Jadwalkan backup harian terenkripsi atau di penyimpanan dengan kontrol akses ketat. Gunakan transaksi konsisten, opsi MySQL dari file privat, SHA256 manifest, rotasi yang disetujui dan akses terbatas. Simpan APP_KEY terpisah sesuai tata kelola kunci. Latih restore pada instance lain, verifikasi jumlah baris dan audit, dan uji aplikasi terhadap restore. [Prosedur backup dan restore](../pr30/runbook.md#1-verifikasi-dan-cadangkan)
8. Jika smoke gagal, hentikan enrolment dan penulisan, set flag false, refresh config cache dan batasi akses. Pulihkan binary/config/dashboard yang kompatibel. Pertahankan audit, riwayat dan antrean perangkat. Jangan rollback skema atau memulihkan di atas data aktif tanpa DBA, restore yang diuji, dan rencana rekonsiliasi write setelah backup.
9. Saat penelitian ditutup, bekukan enrolment, hentikan penerbitan PIN, rekonsiliasi dan catat draf tersisa, ekspor berizin, cocokkan jumlah baris dan checksum, lalu arsipkan schema, versi instrumen, audit, manifest ekspor dan kunci sesuai kebijakan institusi. Cabut token staf/pasien, nonaktifkan pilot dan verifikasi endpoint menolak akses. Jadwal retensi dan penghapusan mengikuti persetujuan institusi yang terdokumentasi.


## Perintah operator untuk provisioning, smoke dan backup

### A. MySQL dan rilis staged

Jalankan SQL di konsol DBA **instance pilot yang terpisah**. Contoh ini memakai FPM dan MySQL pada host yang sama melalui TCP loopback. Jika MySQL berada di host terpisah, ubah identitas host akun ke IP runner yang disetujui dan verifikasi TLS antarhost. Catat `@@server_uuid` pilot dan UAT secara terpisah dan pastikan berbeda sebelum melanjutkan. Gunakan output kata sandi acak hanya di secret manager privat.

```sql
SELECT @@server_uuid, @@port, VERSION();
CREATE DATABASE telenapas_research CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'telenapas_runtime'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;
CREATE USER 'telenapas_migrate'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT, INSERT, UPDATE, DELETE ON telenapas_research.* TO 'telenapas_runtime'@'127.0.0.1';
GRANT ALL PRIVILEGES ON telenapas_research.* TO 'telenapas_migrate'@'127.0.0.1';
```

Tetapkan `APPROVED_SHA`, `STAGED_RELEASE`, `PILOT_ENV_FILE` (env runtime root atau FPM sesuai mekanisme host), `PILOT_STORAGE` (path private khusus pilot) dan `PHP_FPM_UNIT` berdasarkan hasil inventaris VM. Volume storage dan akses worker harus disiapkan oleh administrator. Tahapan ini mengasumsikan `STAGED_RELEASE` adalah direktori baru.

```bash
set -euo pipefail
git -C /var/www/telenapas fetch origin main
git -C /var/www/telenapas merge-base --is-ancestor "$APPROVED_SHA" origin/main
mkdir "$STAGED_RELEASE"
git -C /var/www/telenapas archive "$APPROVED_SHA" | tar -x -C "$STAGED_RELEASE"
cd "$STAGED_RELEASE"
corepack pnpm install --frozen-lockfile
VITE_API_BASE_URL=https://telenapas.sintaraniapp.net/api/v1 corepack pnpm build
cd apps/api
composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
test -f "$PILOT_ENV_FILE"
test -d "$PILOT_STORAGE"
ln -s "$PILOT_ENV_FILE" .env
```

Hubungkan `PILOT_STORAGE` sebagai `storage` pada rilis staged menggunakan mekanisme volume/symlink yang disetujui. Pastikan direktori `framework/cache`, `framework/sessions`, `framework/views`, dan `logs` tersedia. Jalankan Artisan sebagai akun layanan sesuai izin deployment. Render config pilot dari env privat, bukan dari direktori UAT.

```bash
php artisan config:clear
php artisan tinker --execute='dump(DB::selectOne("SELECT DATABASE() AS db, @@server_uuid AS instance_id"));'
php artisan migrate:status
# Hanya dari shell migrasi yang diberi DB_USERNAME dan DB_PASSWORD privat oleh DBA.
php artisan migrate --force
# Keluar dari shell migrasi, kembali dengan env akun runtime.
php artisan config:cache
php artisan migrate:status
sudo nginx -t
sudo systemctl status "$PHP_FPM_UNIT" --no-pager
```

Pada DB baru, `migrate:status` sebelum migrasi dapat melaporkan tabel migrasi belum ada. Verifikasi schema secara terpisah sebelum melanjutkan. Review vhost agar dashboard menggunakan `apps/dashboard/dist`, route API dan `/up` memakai front controller Laravel, dan target socket cocok dengan unit FPM. Pertahankan TLS dan routing Tunnel existing. Setelah persetujuan aktivasi, arahkan release melalui mekanisme symlink/vhost host, validasi konfigurasi FPM, kemudian jalankan `sudo systemctl reload "$PHP_FPM_UNIT" nginx`.

### B. Smoke HTTPS dan rollback

```bash
BASE=https://telenapas.sintaraniapp.net
curl -fsS "$BASE/up" -o /dev/null
curl -fsS "$BASE/" -o /dev/null
curl -fsS "$BASE/api/v1/health" | jq -e '.database == "connected"'
curl -fsS "$BASE/api/v1/research-pilot/profile" | jq -e '.profile == "TELENAPAS_RESEARCH_PILOT"'
test "$(curl -sS -o /dev/null -w '%{http_code}' "$BASE/api/v1/synthetic-uat/profile")" = 404
test "$(curl -sS -o /dev/null -w '%{http_code}' -H 'Accept: application/json' "$BASE/api/v1/auth/me")" = 401
```

Saat rehearsal, uji juga API UAT dengan header `X-TeleNapas-Mode: research-pilot` dan pastikan 503. Pada APK, coba kedua arah dengan akun uji dan verifikasi request PIN maupun token tidak dikirim ke lingkungan yang tidak cocok. Jika smoke gagal, nonaktifkan flag pilot melalui env privat, jalankan `php artisan config:cache`, validasi Nginx dan reload FPM sebelum mengalihkan vhost ke versi kompatibel. Uji kembali bahwa profil pilot tidak tersedia. Simpan database dan bukti audit.

### C. Backup harian dan latihan restore

Siapkan direktori backup dengan akses terbatas, file opsi klien `PILOT_BACKUP_MYSQL_CNF` mode 0600, dan akun backup terpisah sesuai DBA. Jadwalkan blok berikut di mekanisme scheduler VM yang sudah disetujui. Bila kebijakan institusi memerlukan enkripsi, gunakan penyimpanan terenkripsi atau enkripsi di jalur penulisan sebelum menyimpan artefak. Kirim salinan terverifikasi ke media terpisah dari instance.

```bash
set -euo pipefail
umask 077
dump=$(mktemp "$PILOT_BACKUP_DIR/telenapas_research-$(date -u +%Y%m%dT%H%M%SZ).XXXXXX")
mysqldump --defaults-extra-file="$PILOT_BACKUP_MYSQL_CNF" --single-transaction \
  --no-tablespaces --set-gtid-purged=OFF --routines --events --triggers telenapas_research > "$dump"
test -s "$dump"
sha256sum "$dump" > "$dump.sha256"
sha256sum -c "$dump.sha256"
```

Untuk latihan restore, DBA menyediakan `RESTORE_MYSQL_CNF` dan `RESTORE_SCHEMA` kosong pada **instance lain**, dengan event scheduler nonaktif. Verifikasi identitas instance dan checksum sebelum restore:

```bash
sha256sum -c "$CHECKSUM_FILE"
mysql --defaults-extra-file="$RESTORE_MYSQL_CNF" "$RESTORE_SCHEMA" \
  -e 'SELECT DATABASE(), @@server_uuid;'
mysql --defaults-extra-file="$RESTORE_MYSQL_CNF" "$RESTORE_SCHEMA" < "$VERIFIED_DUMP"
```

Verifikasi tabel, trigger, audit, jumlah baris dan pembacaan terenkripsi dengan kunci pilot yang diakses melalui jalur terotorisasi. Uji aplikasi pada rehearsal yang mereplikasi nama schema yang diwajibkan guard, memakai instance restore terisolasi. Jangan menguji restore di atas schema aktif.
