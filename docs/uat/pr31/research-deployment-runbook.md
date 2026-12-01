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

   Verifikasi APK menggunakan `apksigner verify --print-certs`, `apkanalyzer` dan `sha256sum`. Uji instalasi, login, timeout, revoked PIN, Harian online/offline serta mode silang pada perangkat fisik. [Prosedur bukti APK](../pr30/device-checklist.md)
7. Jadwalkan backup harian terenkripsi atau di penyimpanan dengan kontrol akses ketat. Gunakan transaksi konsisten, opsi MySQL dari file privat, SHA256 manifest, rotasi yang disetujui dan akses terbatas. Simpan APP_KEY terpisah sesuai tata kelola kunci. Latih restore pada instance lain, verifikasi jumlah baris dan audit, dan uji aplikasi terhadap restore. [Prosedur backup dan restore](../pr30/runbook.md#1-verifikasi-dan-cadangkan)
8. Jika smoke gagal, hentikan enrolment dan penulisan, set flag false, refresh config cache dan batasi akses. Pulihkan binary/config/dashboard yang kompatibel. Pertahankan audit, riwayat dan antrean perangkat. Jangan rollback skema atau memulihkan di atas data aktif tanpa DBA, restore yang diuji, dan rencana rekonsiliasi write setelah backup.
9. Saat penelitian ditutup, bekukan enrolment, hentikan penerbitan PIN, rekonsiliasi dan catat draf tersisa, ekspor berizin, cocokkan jumlah baris dan checksum, lalu arsipkan schema, versi instrumen, audit, manifest ekspor dan kunci sesuai kebijakan institusi. Cabut token staf/pasien, nonaktifkan pilot dan verifikasi endpoint menolak akses. Jadwal retensi dan penghapusan mengikuti persetujuan institusi yang terdokumentasi.
