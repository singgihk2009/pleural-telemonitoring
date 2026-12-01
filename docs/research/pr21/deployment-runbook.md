# PR-21 — Runbook administrator TeleNapas Development/UAT

Target yang diminta adalah `/var/www/telenapas` dan
`https://telenapas.sintaraniapp.net`. [Audit tree](current-status.md)
menemukan Compose untuk development lokal, profil EAS internal dan CI.
Vhost, service manager, jalur rilis aktif, MySQL target, akses backup, serta
SHA live harus diverifikasi oleh administrator. Panduan ini disiapkan untuk
eksekusi manual setelah persetujuan. Jika domain atau instance berbagi
lingkungan produksi/data studi, hentikan rencana UAT dan sediakan isolasi dulu.

## 1. Preflight dan keputusan lanjut

1. Verifikasi pemilik host dan otorisasi, pemetaan DNS/TLS, serta isolasi UAT.
   Catat vhost/document root, mekanisme routing API, path PHP runtime atau
   container, PHP 8.4/Composer, MySQL 8.4, Node 24, pnpm 10.28.2, lokasi env
   privat, storage dan direktori artefak. Catat cara reload dari konfigurasi
   yang ditemukan. Tidak ada nama unit Nginx/PHP-FPM yang ditetapkan oleh
   repository. Compose localhost merupakan referensi kerja dan pengujian.
2. Pada checkout yang **telah dikonfirmasi** sebagai milik target tersebut,
   periksa metadata sebelum mengubah apa pun:

   ```bash
   git -C /var/www/telenapas status --short
   git -C /var/www/telenapas rev-parse HEAD
   git -C /var/www/telenapas remote get-url origin
   git -C /var/www/telenapas log -5 --oneline
   ```

   Periksa origin secara privat bila URL memuat kredensial. Jika path bukan
   checkout, gunakan lokasi checkout yang dicatat administrator. Simpan SHA
   live, SHA rilis yang disetujui, artefak dashboard/APK, konfigurasi layanan
   aktif dan kondisi awal health. Hentikan jika ada perubahan lokal tak
   dikenal, rilis tidak dapat ditelusuri, atau checks pada SHA belum hijau.
3. Verifikasi database dari koneksi **yang benar-benar dipakai** API kandidat.
   Ikuti prosedur DBA untuk host, schema, versi, larangan akses cross-schema,
   kapasitas lock/table rebuild, `php artisan migrate:status`, serta hak akun
   migrasi dan runtime yang terpisah. Untuk fixture publikasi atau preview yang
   bergantung pada synthetic UAT, guard existing memerlukan
   `APP_ENV=uat`, `TELENAPAS_SYNTHETIC_UAT=true`, MySQL, dan schema
   `telenapas_synthetic_uat_test`. Cocokkan guard aktual sebelum melanjutkan.
   Runtime harus menggunakan `APP_DEBUG=false`, APP_KEY UAT yang sudah
   dikelola dan kredensial khusus. Lindungi kunci yang diperlukan untuk
   membuka data tersimpan. Jaga konfigurasi pembutaan dan otorisasi existing.

## 2. Backup dan uji restore

1. Jadwalkan jendela perawatan. Hentikan sementara penulisan UAT dan pekerjaan
   antrean/DDL yang relevan sesuai konfigurasi host. Ambil snapshot VM/volume
   bila didukung. Buat dump schema **UAT yang telah diverifikasi** dan simpan
   terpisah dari checkout, dengan akses minimum, enkripsi, retensi dan
   manifest. Gunakan file opsi MySQL privat yang menunjuk host sumber yang tepat.

   ```bash
   umask 077
   mysqldump --defaults-extra-file="$UAT_SOURCE_MYSQL_OPTIONS" \
     --single-transaction --no-tablespaces --set-gtid-purged=OFF \
     --routines --events --triggers "$UAT_SCHEMA" > "$UAT_BACKUP"
   test -s "$UAT_BACKUP"
   sha256sum "$UAT_BACKUP"
   ```

   Administrator harus menyiapkan opsi privat, schema dan jalur output unik
   sebelum menjalankan. Simpan kunci, konfigurasi, storage dan artefak rilis
   sesuai kebijakan backup terpisah. Perintah gagal berarti backup belum sah.
2. Buat schema restore baru di instance terisolasi. Konfirmasi host dan nama
   target berbeda dari sumber, serta event scheduler tidak akan menjalankan
   pekerjaan yang dipulihkan. Gunakan akun restore berizin.

   ```bash
   mysql --defaults-extra-file="$UAT_RESTORE_MYSQL_OPTIONS" "$UAT_RESTORE_SCHEMA" < "$UAT_BACKUP"
   ```

   Cocokkan checksum artefak, riwayat migrasi, jumlah baris tabel kritis,
   contoh sintetis yang diketahui, trigger, foreign key dan definisi kolom
   generated. Verifikasi kompatibilitas user/DEFINER dan jalankan smoke
   aplikasi pada schema restore. Jika restore tak dapat dibuktikan, hentikan
   release. Jangan memulihkan di atas database aktif untuk latihan.

## 3. Persiapkan dan aktifkan rilis

1. Operator menjalankan `git fetch origin main` pada checkout terverifikasi
   dan memastikan SHA yang di-review ada. Gunakan staging/rilis baru dengan
   layout kompatibel dengan host. Jika host sudah memakai rilis atomik,
   pertahankan mekanisme itu. Contoh menyiapkan tree bersih dengan
   `git archive` dari checkout terverifikasi:

   ```bash
   set -euo pipefail
   git -C "$UAT_CHECKOUT" cat-file -e "$APPROVED_SHA^{commit}"
   mkdir "$STAGED_RELEASE"
   git -C "$UAT_CHECKOUT" archive "$APPROVED_SHA" | tar -x -C "$STAGED_RELEASE"
   cd "$STAGED_RELEASE"
   corepack pnpm install --frozen-lockfile
   VITE_API_BASE_URL=https://telenapas.sintaraniapp.net/api/v1 corepack pnpm build
   cd apps/api
   composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
   ```

   Pasang environment dan storage UAT yang disetujui sesuai deployment
   existing sebelum menjalankan Artisan. Dashboard dan API same-origin
   menghindari perubahan CORS dev. Pertahankan routing `/api/v1/` dan health
   API pada aplikasi Laravel serta jadikan hanya direktori publik/artefak
   Vite yang dapat dijangkau web.
2. Review migrasi tertunda. Jalankan terlebih dahulu pada restore/rehearsal
   dengan MySQL yang sepadan. Migrasi kalender terakhir menambah dua tanggal,
   FK dan perubahan generated `hari_ke` yang dapat membangun ulang tabel.
   Cek waktu, lock, dan penghitungan histori. Pastikan tanggal tindakan
   tak diturunkan dari tanggal pulang. Schema Health-ITUES/Edukasi tidak
   memberikan persetujuan publikasi.
3. Setelah sign-off DBA, lakukan migrasi pada UAT target dengan kredensial
   migrasi sementara dan config cache yang sudah dikosongkan. Periksa tujuan
   lagi, lalu dari API staged:

   ```bash
   php artisan config:clear
   php artisan migrate:status
   # Operator mengaktifkan env akun migrasi privat pada perintah berikut.
   php artisan migrate --force
   # Lepas env akun migrasi. Bangun kembali cache dengan akun runtime UAT.
   php artisan config:cache
   php artisan migrate:status
   ```

   Cocokkan migrasi terbaru dan data sintetis sebelum mengganti rilis.
   Hentikan bila SQL gagal karena DDL MySQL bisa meninggalkan perubahan
   parsial. Jangan menjalankan reset, reseed atau migrasi ulang secara buta.
4. Aktifkan staged release, arahkan dashboard ke `apps/dashboard/dist`
   dan API ke runtime yang telah diverifikasi dengan public root Laravel.
   Gunakan perintah validasi konfigurasi dan reload yang ditemukan saat
   preflight. Catat SHA aktif dan simpan rilis sebelumnya. Jalankan smoke
   sebelum membuka penulisan UAT kembali. Input tanggal tindakan peserta
   sintetis yang sah sebelum menguji pengiriman baru.

## 4. Smoke HTTPS dan rollback

Dari jaringan yang dapat menjangkau host, gunakan verifikasi TLS normal:

```bash
curl --fail --silent --show-error https://telenapas.sintaraniapp.net/up
curl --fail --silent --show-error https://telenapas.sintaraniapp.net/api/v1/health
curl --fail --silent --show-error https://telenapas.sintaraniapp.net/
```

Cocokkan health database `connected`, judul dashboard, aset JS dari build
yang tercatat, serta respons 401 tanpa token pada endpoint protected.
Lanjutkan login, RBAC, tanggal tindakan, Daily Assessment, edukasi dan
Health-ITUES sesuai [checklist](uat-checklist.md). Gunakan akun sintetis.
Health dan TLS tidak sendiri membuktikan versi yang sedang aktif.

Saat smoke gagal, tahan penulisan dan arahkan kembali artefak/dashboard
serta API ke rilis terakhir yang kompatibel melalui mekanisme host yang
terverifikasi. Setelah migrasi kalender, jangan buka penulisan oleh API
lama yang menghitung hari memakai tanggal pulang. Biarkan schema maju bila
aman. Jika kompatibilitas tidak terbukti, pertahankan mode perawatan dan
libatkan DBA. Pemulihan database hanya lewat prosedur yang disetujui,
dengan restore terverifikasi, preservasi audit dan rekonsiliasi perubahan
setelah waktu backup. Jangan melakukan rollback kalender yang akan
menghapus tanggal tindakan atau mengubah riwayat.

## 5. Android APK untuk UAT internal

Dari checkout Git yang bersih pada SHA yang disetujui dan setelah HTTPS
UAT dapat dijangkau, pastikan runtime synthetic dan pemeriksaan build lokal.
Profil yang ada adalah `uat`, package `id.telenapas.patient.uat`, scheme
`telenapas-uat`, internal APK, dan API
`https://telenapas.sintaraniapp.net/api/v1` yang masuk bundle:

```bash
cd apps/mobile
APP_VARIANT=uat EXPO_PUBLIC_SYNTHETIC_UAT=release \
  EXPO_PUBLIC_API_BASE_URL=https://telenapas.sintaraniapp.net/api/v1 \
  corepack pnpm exec expo config --type public
# Setelah otorisasi terpisah atas proyek, signing, kuota dan audience:
npx eas-cli@latest build --platform android --profile uat
```

Ikuti [panduan APK existing](../../mobile/APK-UAT.md) untuk inspeksi archive,
versionCode, sign dan instalasi. Rekam build ID, fingerprint, hash APK,
paket dan SHA. Batasi distribusi internal, lalu uji perangkat fisik.
Jangan gunakan profil ini bila domain ternyata menuju instance data asli.
APK dan API harus disetujui sebagai pasangan rilis. Tidak ada EAS build
atau deployment yang dijalankan saat menyusun runbook ini.
