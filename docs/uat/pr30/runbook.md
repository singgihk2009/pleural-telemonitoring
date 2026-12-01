# Runbook administrator · VM dan APK UAT

Target yang diminta adalah `/var/www/telenapas` dengan `https://telenapas.sintaraniapp.net/api/v1`. Repository mendokumentasikan Compose dan profil EAS. Vhost, tunnel Cloudflare, PHP-FPM, path rilis aktif dan DB live belum diverifikasi dari Cloud. Eksekusi manual hanya pada host UAT yang disetujui.

## 1. Verifikasi dan cadangkan

1. Catat output `git -C /var/www/telenapas status --short`, `git -C /var/www/telenapas rev-parse HEAD` dan origin secara privat. Ambil SHA **main** yang lolos review/CI sebagai `APPROVED_SHA`. Catat SHA live, artefak dashboard/API terdahulu, lokasi secret, volume storage, vhost, unit PHP-FPM dan unit tunnel yang benar-benar aktif. Gunakan `sudo nginx -t` dan baca konfigurasi vhost/tunnel dengan akses administrator. Verifikasi tunnel meneruskan hostname ke vhost dan origin yang dimaksud.
2. Pastikan hostname, DB instance, akun, APP_KEY dan storage didedikasikan untuk UAT sintetis. Berhenti jika hostname atau runtime masih melayani data penelitian. Jangan mengganti origin, menyalin data nyata atau mengalihkan hostname berbagi layanan. Profil APK `uat` memerlukan domain yang ditetapkan. Jika hostname tidak dapat dialokasikan, profil `synthetic-uat` dengan domain/package terpisah memerlukan keputusan release terpisah.
3. Gunakan opsi klien MySQL privat dengan mode 0600. Verifikasi `SELECT DATABASE(), VERSION()` untuk schema `telenapas_synthetic_uat_test` pada MySQL 8.4 dan cek penanda seluruh peserta di schema tersebut. Ambil backup saat penulisan UAT dijeda. Tetapkan `UAT_BACKUP` sebagai filepath baru di luar repo.

   ```bash
   set -euo pipefail
   umask 077
   UAT_SCHEMA=telenapas_synthetic_uat_test
   test ! -e "$UAT_BACKUP"
   mysql --defaults-extra-file="$UAT_SOURCE_MYSQL_OPTIONS" "$UAT_SCHEMA" \
     -e 'SELECT DATABASE(), VERSION();'
   mysqldump --defaults-extra-file="$UAT_SOURCE_MYSQL_OPTIONS" \
     --single-transaction --no-tablespaces --set-gtid-purged=OFF --routines --events --triggers \
     "$UAT_SCHEMA" > "$UAT_BACKUP"
   test -s "$UAT_BACKUP"
   sha256sum "$UAT_BACKUP" > "$UAT_BACKUP.sha256"
   sha256sum --check "$UAT_BACKUP.sha256"
   ```

4. Uji restore di **instance lain** dengan event scheduler nonaktif, schema kosong, dan akun restore terpisah. Cocokkan tabel, jumlah baris, constraint/trigger, dan status migrasi. Simpan backup, checksum, storage dan secret secara terproteksi. Hentikan rilis bila pemulihan belum terbukti. [Rincian restore](../../research/pr21/deployment-runbook.md#2-backup-dan-uji-restore)

## 2. Stage dan aktivasi manual

Dari shell operator, isi `UAT_CHECKOUT` dengan checkout terverifikasi dan `STAGED_RELEASE` dengan direktori rilis baru. Gunakan endpoint exact yang disetujui dan jangan simpan secret di checkout.

```bash
set -euo pipefail
git -C "$UAT_CHECKOUT" fetch origin main
git -C "$UAT_CHECKOUT" merge-base --is-ancestor "$APPROVED_SHA" origin/main
mkdir "$STAGED_RELEASE"
git -C "$UAT_CHECKOUT" archive "$APPROVED_SHA" | tar -x -C "$STAGED_RELEASE"
cd "$STAGED_RELEASE"
node --version
corepack pnpm --version
corepack pnpm install --frozen-lockfile
VITE_API_BASE_URL=https://telenapas.sintaraniapp.net/api/v1 \
  VITE_SYNTHETIC_MONITORING=true VITE_SYNTHETIC_COMMUNICATION=true \
  VITE_SYNTHETIC_RESEARCH=true corepack pnpm build
cd apps/api
composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
```

1. Hubungkan env privat UAT dan storage sesuai mekanisme host. Pertahankan rahasia lama yang memang milik UAT. Set `APP_ENV=uat`, `APP_DEBUG=false`, `TELENAPAS_SYNTHETIC_UAT=true`, `TELENAPAS_SYNTHETIC_MONITORING=true`, `TELENAPAS_SYNTHETIC_COMMUNICATION=true`, `TELENAPAS_HEALTH_ITUES_COLLECTION=true`. Nomor kontak uji opsional dari secret server sesuai PR-28. Tidak perlu secret FCM, webhook, atau WhatsApp.
2. Verifikasi PHP 8.4 / Composer 2 dan akun worker FPM. Source dan dashboard dist hanya perlu izin baca. Worker harus dapat menulis ke `storage` dan `bootstrap/cache`; siapkan juga `storage/framework/views`, `storage/framework/cache` dan `storage/framework/sessions`. Pastikan env/secret hanya terbaca oleh akun yang memerlukannya. Jangan menggunakan izin 777. Laravel document root harus `apps/api/public`, dashboard `apps/dashboard/dist`; periksa penanganan `/up` dan `/api/v1/` ke Laravel.
3. Dari direktori API staged jalankan `php artisan config:clear`, `php artisan view:clear` dan `php artisan migrate:status`. Perlihatkan hasil read-only koneksi sebelum migrasi:

   ```bash
   php artisan tinker --execute='dump(DB::selectOne("SELECT DATABASE() AS db, VERSION() AS version"));'
   ```

   Ulangi verifikasi untuk akun migrasi privat sebelum `php artisan migrate --force`. Review migrasi pada restore dahulu, khususnya tabel dan trigger immutable. PR-30 tidak menambah migrasi. Setelah admin melepas env akun migrasi, jalankan `php artisan config:cache` dengan akun runtime dan periksa `php artisan migrate:status`. Hindari `cache:clear` terhadap cache bersama. Jangan gunakan reset, truncate, seed ulang atau `migrate:fresh`.
4. Jalankan pemeriksaan konfigurasi Nginx dan tes konfigurasi biner PHP-FPM yang ditemukan pada preflight. Aktifkan rilis dengan mekanisme host yang sudah ada. Reload unit PHP-FPM dan Nginx yang telah diverifikasi secara manual saja. Pastikan `systemctl status` untuk Nginx, PHP-FPM dan Cloudflare Tunnel menunjukkan kondisi sehat, lalu uji HTTPS dengan verifikasi TLS normal.

   ```bash
   UAT_URL=https://telenapas.sintaraniapp.net
   curl -fsS "$UAT_URL/up" -o /dev/null
   curl -fsS "$UAT_URL/api/v1/health"
   curl -fsS "$UAT_URL/api/v1/synthetic-uat/profile" | jq -e '.profile == "TELENAPAS_SYNTHETIC_UAT" and .health_itues == true'
   curl -fsS "$UAT_URL/" -o /dev/null
   ```

   Periksa juga API terlindungi tanpa sesi (401), hak akses akun, main SHA yang aktif, dan pemuatan dashboard. Jangan lanjut ke PIN/APK bila pemeriksaan profil gagal.

## 3. Akun dan publikasi sintetis

Simpan file kredensial di luar repo dengan mode 0600. Buat secret baru sekali jika belum disediakan. Dari root rilis, setelah isolasi diverifikasi:

```bash
umask 077
python3 scripts/synthetic-uat.py --credentials "$UAT_ACCOUNTS" --generate-credentials
python3 -c 'import json,sys;print(json.load(open(sys.argv[1]))["researcher_password"])' "$UAT_ACCOUNTS" |
  (cd apps/api && php artisan telenapas:provision-synthetic-researcher)
python3 scripts/synthetic-uat.py --api-base https://telenapas.sintaraniapp.net/api/v1 \
  --credentials "$UAT_ACCOUNTS" --cohort REPORT --include-control
```

Akun peneliti adalah `synthetic-uat-researcher@example.invalid`. Gunakan Day 15 sebagai pasien untuk skenario `KELUARGA`; atribusi dicatat pada isian. Day 30 kontrol dipakai pada dashboard tanpa PIN. Untuk perawat sintetis, operator menjalankan `php artisan telenapas:create-staff` di API UAT, memilih `PERAWAT_PEMANTAU` dan akun `synthetic-uat-nurse@example.invalid` serta kata sandi privat. Uji login dan tolak akses researcher-only. Akses data perawat pada API lama tetap memerlukan penugasan peserta, dan acknowledgement simulasi dilakukan peneliti. Jangan memberi role peneliti untuk melewati semantik akses perawat.

Peneliti memeriksa kandidat dan sumber materi sebelum mengonfirmasi. Publikasi memakai API existing dan CAS. Perintah ini tindakan manual terpisah yang menunggu persetujuan peneliti.

```bash
python3 scripts/synthetic-uat.py --api-base https://telenapas.sintaraniapp.net/api/v1 \
  --credentials "$UAT_ACCOUNTS" --cohort REPORT --include-control --publish --confirm-publication
```

Ulangi untuk tanggal WIB baru setelah memeriksa masa berlaku. Gunakan `--cohort SMOKE --smoke` untuk tes yang menulis tanpa memakai akun laporan. [Bootstrap lokal dan kontrak publikasi](../pr26/README.md)

## 4. Build internal dan bukti artefak

Pastikan checkout bersih pada SHA rilis yang disetujui. Verifikasi akun EAS yang berizin, kuota, Android keystore remote untuk package ini dan lingkungan `preview`. Jangan mengubah project ID atau membuat kredensial baru untuk menutupi kunci yang belum tersedia.

```bash
cd apps/mobile
npx --yes eas-cli@latest build --platform android --profile uat --non-interactive --wait
```

Catat build ID/URL yang benar-benar dikembalikan EAS. Unduh artefak ke media privat, simpan sebagai `TeleNapas-UAT-v1.0.0-20261201.apk` untuk bukti periode laporan, dan verifikasi dengan Android SDK yang disetujui:

```bash
sha256sum TeleNapas-UAT-v1.0.0-20261201.apk
apksigner verify --print-certs TeleNapas-UAT-v1.0.0-20261201.apk
apkanalyzer manifest application-id TeleNapas-UAT-v1.0.0-20261201.apk
apkanalyzer manifest version-name TeleNapas-UAT-v1.0.0-20261201.apk
apkanalyzer manifest version-code TeleNapas-UAT-v1.0.0-20261201.apk
adb devices -l
adb install -r TeleNapas-UAT-v1.0.0-20261201.apk
```

Bandingkan sertifikat dengan APK UAT internal sebelumnya sebelum upgrade. Jika signer berbeda, hentikan dan selesaikan dengan pengelola signing. Jangan uninstall sebagai jalan pintas ketika perangkat menyimpan draf offline. [Bukti fisik dan screenshot](device-checklist.md)

## 5. Rollback

Hentikan penulisan dan distribusi APK bila smoke gagal. Kembalikan dashboard dan API ke artefak kompatibel melalui mekanisme rilis host. Pertahankan log, audit, dan backup. Jangan menjalankan API lama yang tidak kompatibel dengan kalender discharge dan provenance tersimpan. Pertahankan skema maju bila aman. Jika kompatibilitas belum dibuktikan, tutup penulisan dan libatkan DBA untuk restore terverifikasi dan rekonsiliasi perubahan setelah backup. Aplikasi offline lama dapat menyimpan draf; gunakan prosedur rekonsiliasi dan jangan menghapus penyimpanan perangkat untuk memperbaiki ketidakcocokan.
