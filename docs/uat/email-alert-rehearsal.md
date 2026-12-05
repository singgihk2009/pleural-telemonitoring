# Kesiapan operasional alert email TeleNapas

## Audit baseline

Basis ed2d860 (PR #38). Compose Synthetic UAT membatasi SMTP nyata ke konfigurasi uji. Guard V2 memerlukan APP_ENV=uat, flag Synthetic UAT dan schema MySQL telenapas_synthetic_uat_test. Research Pilot memakai APP_ENV=research dan telenapas_research, dengan akun, APP_KEY, penyimpanan dan backup terpisah. Audit dilakukan atas source dan dokumentasi. Host aktif, volume, kredensial serta Gmail live belum diverifikasi. [Runbook Research Pilot](pr31/research-deployment-runbook.md) · [Runbook Gmail](gmail-smtp-notifications.md)

## Perilaku

- V2 tetap memakai VAS saat ini. Hijau tidak membuat notifikasi. Template kuning meminta peninjauan dan template merah meminta peninjauan segera. Keduanya ditandai sebagai UAT dan tidak memuat identitas, VAS, diagnosis, kontak atau kode kasus. Email smoke tetap generik.
- Penerima diverifikasi saat staging dan saat drain. Staf harus aktif serta punya role dan akses monitoring. Perawat dan perawat cadangan memerlukan penugasan aktif yang cocok. SMTP memakai daftar ID/alamat yang diverifikasi operator dan akun harus tetap cocok dengan hash alamat dari staging.
- Peneliti berwenang mendapat jumlah agregat konfigurasi invalid dan akun yang tidak tersedia atau tidak memenuhi syarat pada saat alert dibuat. Jika tidak ada penerima berwenang, dashboard menampilkan peringatan. Proyeksi ini tidak memuat daftar alamat, nama atau ID staf.
- Dashboard menampilkan status pending, SMTP accepted, failed, uncertain, cancelled dan simulated. Panel riwayat menampilkan maksimal 20 entri audit terbaru per delivery, termasuk percobaan, pemulihan klaim, dan retry manual. Nomor percobaan tersedia untuk percobaan baru. Audit lengkap tetap tersimpan. Konfirmasi petugas terpisah dari status SMTP.
- Worker memproses koneksi awal yang diketahui gagal dan penolakan sementara dengan backoff terbatas. Autentikasi permanen membutuhkan pemeriksaan operator. Timeout dengan fase pengiriman tidak diketahui dan klaim worker yang kedaluwarsa berstatus UNCERTAIN dan tidak otomatis direplay. Pesan mentah provider tidak disimpan. SMTP berjalan setelah transaksi asesmen sehingga kegagalan pengiriman tidak menghalangi asesmen, F4, atau alert dashboard.

## Deployment dan rehearsal

1. Siapkan instance MySQL, akun, volume, APP_KEY, cache dan backup terpisah dari lingkungan aktif. Pertahankan nama schema dan APP_ENV yang diwajibkan guard Synthetic UAT dalam instance rehearsal. Periksa identitas instance dan schema melalui koneksi aplikasi. Gunakan URL, Compose project dan env privat terpisah. Jangan salin pasien atau dump Research Pilot.
2. Catat SHA dan backup data sintetis, konfigurasi privat, serta dashboard. Verifikasi restore pada instance terpisah. Hentikan API dan worker sebelum mengganti source yang di-bind mount. Periksa `php artisan migrate:status` dan `php artisan migrate --pretend --force` pada target terverifikasi. PR ini tidak menambah migrasi. Rehearsal harus sudah memiliki migrasi sampai 19. Jalankan API dan dashboard dari SHA yang sama.
3. Mulai dengan mode array dan staf fixture. Uji VAS 39, 40, 69 dan 70. Hanya kuning dan merah menghasilkan delivery. Periksa F4, dashboard, penugasan perawat/cadangan, audit, konfirmasi petugas dan penolakan akses. Uji konfigurasi salah, koneksi gagal, penolakan autentikasi, timeout dan restart worker melalui mock. Ulangi submit yang sama dan drain setelah accepted untuk memastikan deduplikasi.
4. Jika SMTP nyata sudah diotorisasi, gunakan hanya kotak masuk staf uji yang ditetapkan. Lakukan preflight dan smoke dengan konfigurasi privat dan opt-in sesuai runbook Gmail. Konfirmasi penerimaan pada kotak masuk, lalu tutup gate smoke. Gunakan hanya peserta sintetis untuk uji alert. Jangan aktifkan email pada Research Pilot.
5. Untuk UNCERTAIN, hentikan worker sebelum investigasi, periksa bukti dari kotak masuk, lalu catat keputusan operator. Gunakan retry eksplisit dengan pengakuan risiko duplikasi hanya setelah pemeriksaan. Penanganan darurat tetap melalui dashboard dan prosedur yang disetujui.

## Rollback

Hentikan scheduler dan worker serta matikan gate SMTP sebelum memulihkan image/source dan dashboard sebelumnya. Pertahankan database, audit dan APP_KEY. Jangan memakai worker sebelum PR #38 pada delivery SMTP. Pertahankan flag WhatsApp outbound nonaktif. Lakukan smoke API tanpa pengiriman setelah rollback.

## Bukti

Pengujian otomatis memakai Mail fake atau mailer mock. SMTP nyata, akses server rehearsal, dan perangkat fisik belum diuji. Tidak ada perubahan skema, instrumen, atau histori WhatsApp.
