# Fondasi notifikasi TeleNapas dan penangguhan WhatsApp

## Audit repositori

Baseline audit `4ddcab5`. PR #33 (`1b155c4`) menambahkan V2, F4, pengelolaan penerima dan outbox mock. PR #34 mendokumentasikan deployment. PR #35 dan #36 mengubah profil, laporan kejadian dan antarmuka tanpa menambah pengiriman eksternal.

| Jalur | Perilaku saat audit |
|---|---|
| `SyntheticMonitoring::observe` | Menyimpan kasus dari VAS absolut pada penyimpanan HARIAN V2, kemudian membuat outbox WhatsApp untuk kuning dan merah. |
| `SyntheticWhatsAppOutbox::drain` | Drain batch dengan lock baris, maksimal lima percobaan dengan backoff. Command `telenapas:drain-synthetic-whatsapp` memanggil mock secara eksplisit. |
| `WhatsAppCloudApiProvider::send` | Adapter diagnostik langsung dengan whitelist nomor uji. Tidak digunakan oleh worker mock. |
| `SyntheticWhatsAppRecipientController`, webhook | Penyimpanan nomor terenkripsi, pengaturan penerima, validasi role, consent, masking, serta status webhook bertanda tangan. Webhook menangani callback masuk. |
| Jadwal pengisian ulang dan inbox | Jadwal VAS ulang memberikan pengingat lokal/in-app. Tidak ada jalur WhatsApp terpisah untuk jadwal tersebut. |
| Storage | `synthetic_whatsapp_outbox`, `synthetic_whatsapp_recipients`, dan audit terpisah dari inbox. Tabel penelitian `notification_deliveries` memiliki constraint FCM/WhatsApp dan tidak dipakai oleh dispatcher sintetis. |
| Mail, Notification, Queue, scheduler | Mail Laravel menyediakan SMTP, log dan array. Default mailer log. Queue dikonfigurasi untuk database secara default, tetapi drain PR #33 memakai command langsung. Tidak ditemukan scheduler atau konfigurasi worker yang menjalankan pengiriman WhatsApp dalam repo. |

## Rencana implementasi

1. Pasang gate pusat pada staging, drain/retry, mock dan adapter Cloud. Batasi drain dengan generasi aktivasi baru. Pertahankan status dan histori generasi lama serta penerimaan webhook.
2. Simpan event dan delivery channel bersama transaksi penyimpanan assessment. Gunakan worker command yang dipanggil setelah commit dan proses claim atomik dengan kunci deduplikasi database.
3. Uji email memakai transport array serta daftar ID staf sintetis. Periksa akses monitoring lagi saat drain. Jangan membuka SMTP atau Research Pilot. Pertahankan in-app dan alert dashboard. Sisakan adapter FCM dan SMTP untuk PR lanjutan.
4. Uji suspend, rollback migrasi pada schema kosong, RBAC, pengiriman duplikat dan hasil V2.

## Arsitektur dan status

`SyntheticAlertNotifications` menerima hanya kasus V2 kuning dan merah pada profil Synthetic UAT terisolasi. V2 tetap memakai VAS saat ini saja. Tidak ada backfill kasus lama. `synthetic_notification_events.case_id` unik. Delivery unik berdasarkan kasus, staf dan kanal. Data tujuan tetap berada di akun staf. Email hanya memuat teks generik dan tidak memuat kode, VAS, diagnosis, nomor telepon atau tautan khusus pasien.

Pemilihan penerima memerlukan ID staf yang diizinkan, akun aktif, role yang berhak, izin dari `ParticipantAccess::monitoringVisible` dan email `@example.invalid`. Worker memeriksa kembali syarat tersebut. Status email **SIMULATED** berarti transport array Laravel selesai. **PROCESSING** yang tertinggal berarti status percobaan tidak pasti dan perlu pemeriksaan operator. **FAILED** dan **PROCESSING** tidak dikirim ulang otomatis. Hal ini mencegah replay apabila worker mati setelah langkah transport. Audit mencatat ID delivery dan hasil yang disederhanakan.

| Kanal | Default | Implementasi |
|---|---|---|
| Email | Nonaktif | Staging dan drain dengan transport array setelah opt-in UAT. SMTP Gmail, validasi konfigurasi dan pengiriman nyata menunggu PR berikutnya. |
| WhatsApp | Nonaktif | Staging dan worker memerlukan flag serta UUID generasi. Legacy PENDING/FAILED dengan generasi null dan generasi yang berbeda tetap utuh dan tidak diproses. Pakai UUID baru untuk setiap aktivasi yang disetujui. |
| FCM | Nonaktif | Flag independen sebagai prasyarat adapter yang akan datang. Tidak ada adapter pengiriman FCM baru. |
| In-app | Aktif | Flag mengatur pembuatan pengingat dan jadwal baru. Histori inbox serta status baca tetap tersedia sesuai kontrol akses existing. |
| Alert dashboard | Aktif | Kasus monitoring dan F4 tetap diproses melalui alur sebelumnya, terlepas dari status transport. |

Migrasi 18 hanya menambah dua tabel dan kolom UUID nullable di outbox lama. Tidak mengubah atau menghapus baris sebelumnya. Pembalikan skema didukung saat tabel event dan generasi masih kosong. Setelah bukti tercatat, rollback source harus mempertahankan schema dan histori.

## Runbook Synthetic UAT

Gunakan jendela maintenance dan preflight isolasi dari [runbook PR #33](PR-33-deployment.md). Pastikan proyek `telenapas-synthetic-uat`, database `telenapas_synthetic_uat_test`, APP_KEY existing dan SHA yang disetujui. Catat jumlah baris outbox beserta status, attempts, dan jadwal retry di bukti operator privat. Cadangkan dan uji restore ke instance terpisah. Jangan membuka koneksi ke DB penelitian.

1. Hentikan invokasi cron drain WhatsApp, worker lama dan API sebelum pergantian source bind mount. Tunggu pekerjaan outbound yang sudah berjalan selesai dan blokir egress ke Graph API pada lingkungan UAT jika tersedia. Terapkan `WHATSAPP_ENABLED=false`, `UAT_NOTIFY_WHATSAPP=false`, dan `UAT_WHATSAPP_GENERATION=` pada konfigurasi privat. Biarkan webhook sesuai kebijakan lingkungan untuk mempertahankan histori callback.
2. Tinjau migrasi dengan `php artisan migrate --pretend --force` lalu jalankan `php artisan migrate --force` melalui container sekali jalan menggunakan akun migrasi terverifikasi. Mulai ulang API dan validasi profil sintetis sebelum membuka trafik. Verifikasi baris WhatsApp lama belum berubah dan generasi null.
3. Untuk uji email, isi `UAT_NOTIFY_EMAIL=true` dan `UAT_NOTIFY_EMAIL_STAFF_IDS=[...]` dengan ID staf fixture berwenang yang memiliki alamat `@example.invalid`. Pertahankan `UAT_NOTIFY_IN_APP=true`. Muat ulang container dengan konfigurasi UAT tersebut. Kredensial SMTP tidak dibutuhkan.
4. Kirim asesmen sintetis VAS hijau, kuning dan merah. Pastikan dashboard dan F4 tampil seperti sebelumnya. Jalankan perintah berikut secara terpisah dari request assessment, atau panggil drain email lewat jadwal operator yang terisolasi.

   ```bash
   "${uat[@]}" exec -T api php artisan telenapas:drain-synthetic-notifications
   "${uat[@]}" exec -T api php artisan telenapas:drain-synthetic-whatsapp
   ```

5. Verifikasi kuning/merah menghasilkan baris email **SIMULATED**, hijau tidak membuat delivery, pengulangan command tidak menduplikasi hasil, dan drain WhatsApp melaporkan suspended. Periksa penerima ditolak setelah perubahan izin. Hasil SIMULATED bukan bukti email diterima atau petugas sudah menindaklanjuti.

## Rollback

Matikan opt-in email, hentikan kedua invokasi drain, pertahankan blokir egress WhatsApp dan `WHATSAPP_ENABLED=false`. Hentikan API sebelum mengganti source bind mount. Pulihkan source/image sebelumnya dan lakukan smoke test. Versi lama belum mengenal flag pusat maupun generasi, sehingga cron/command WhatsApp versi lama harus tetap berhenti. Pertahankan migrasi 18 dan semua histori. Untuk pemulihan database, gunakan restore terisolasi dan rekonsiliasi perubahan sesudah backup sebelum pengalihan. Jangan mengisi generasi untuk antrean lama.
