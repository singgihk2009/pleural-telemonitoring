# Gmail SMTP TeleNapas

Basis `d3a404f` (PR #37). Untuk rilis ini Gmail SMTP adalah satu-satunya kanal eksternal. Pengiriman nyata dibatasi pada kasus **Synthetic UAT terisolasi** dan alamat staf uji yang telah diverifikasi operator. Research Pilot dan peserta nyata tetap di luar cakupan. WhatsApp outbound terkunci di rilis ini, termasuk jika konfigurasi lama masih memuat flag aktif. Histori, pengaturan penerima, dan callback historis tetap tersedia sesuai gate yang sudah berlaku.

## Alur dan izin

1. Penyimpanan asesmen V2 tetap menghitung klasifikasi dari VAS saat ini saja. Hijau 0–39, kuning 40–69, merah 70–100. Kuning dan merah membuat event dan delivery pada transaksi existing. F4, dashboard, dan konfirmasi staf berjalan terpisah dari SMTP.
2. Email membutuhkan staf aktif dengan role penelitian atau perawat yang diizinkan dan visibilitas monitoring atas peserta. Mode `smtp` juga membutuhkan entri ID staf → alamat persis pada konfigurasi yang telah diverifikasi operator. Alamat akun harus tetap cocok saat drain. Mode `array` hanya menggunakan staf fixture beralamat `@example.invalid`. Tidak ada endpoint baru untuk mencari penerima.
3. Migrasi 19 menambah metadata mode, hash alamat, percobaan, jadwal retry dan klaim pada outbox existing. Baris lama memiliki mode `array`, sehingga pergantian ke SMTP tidak mengirim ulang antrean simulasi. Kunci unik kasus/staf/kanal dan Message-ID stabil membantu penelusuran; SMTP tidak menjamin deduplikasi di sisi penerima.
4. Worker satu batch melakukan claim atomik sebelum transport dan memeriksa ulang staf serta alamat. Penolakan SMTP sementara menjalani backoff 30, 60, 120 dan 240 detik, maksimal lima percobaan. Ketidaksiapan konfigurasi juga dibatasi oleh jadwal tersebut. Penolakan permanen membutuhkan pemeriksaan operator. Timeout, koneksi terputus, dan klaim worker berumur dua menit dicatat sebagai **UNCERTAIN** tanpa replay otomatis karena pesan mungkin sudah diterima SMTP.
5. Dashboard peneliti menampilkan ID delivery, mode, status, percobaan dan kode kegagalan yang aman. Audit mencatat hasil tanpa alamat atau respons provider. **ACCEPTED** berarti server SMTP menerima pesan. Tetap tangani alert melalui dashboard dan jalur tanggap darurat yang disetujui. Email generik tidak memuat kode peserta, VAS, gejala, atau nama.

## Konfigurasi privat

Gunakan file env berizin terbatas di luar Git dan konfigurasi terpisah per lingkungan. Jangan mencetak hasil `docker compose config` dengan env rahasia atau menempatkan app password dalam shell history. Gmail atau Google Workspace harus mengizinkan SMTP dengan app password dan verifikasi dua langkah. Mailer khusus menggunakan TLS implisit `smtp.gmail.com:465`, dan alamat From mengikuti akun pengirim.

| Variabel Compose Synthetic UAT | Penggunaan |
|---|---|
| `UAT_NOTIFY_EMAIL` | Default false; true setelah persetujuan uji |
| `UAT_NOTIFY_EMAIL_MODE` | `array` default, `smtp` memilih Gmail |
| `UAT_NOTIFY_SMTP_ENABLED` | Default false; diperlukan dalam mode SMTP |
| `UAT_NOTIFY_SMTP_SMOKE_ENABLED` | Default false; jendela uji smoke saja |
| `UAT_NOTIFY_SMTP_VERIFIED_STAFF` | JSON privat pemetaan ID staf ke alamat uji terverifikasi. Ukuran dan isi harus diperiksa oleh operator sebelum aktivasi. Default kosong |
| `UAT_GMAIL_USERNAME`, `UAT_GMAIL_APP_PASSWORD` | Akun pengirim dan app password tanpa spasi, keduanya dikelola sebagai secret |
| `UAT_NOTIFY_EMAIL_STAFF_IDS` | Daftar ID fixture untuk mode array |
| `TELENAPAS_NOTIFY_WHATSAPP`, `TELENAPAS_WHATSAPP_GENERATION`, `WHATSAPP_ENABLED` | Compose menetapkan false, kosong, false |

Untuk instalasi Laravel tanpa Compose, padanan nama variabel `TELENAPAS_*` tersedia di `apps/api/.env.example`. Jika kredensial telah tercetak pada log atau terminal bersama, rotasi app password sebelum melanjutkan.

## Deployment Synthetic UAT dan smoke

1. Operator melakukan preflight, backup dan restore rehearsal mengikuti [runbook fondasi](notification-foundation.md). Cocokkan hash source dan target MySQL `telenapas_synthetic_uat_test`. Tutup trafik dan hentikan API/worker sebelum beralih source bind mount. Pertahankan APP_KEY dan data sebelumnya.
2. Tinjau migrasi 19 terlebih dahulu. Terapkan dalam container sekali jalan dengan kredensial migrasi milik UAT. Mulai ulang API dan uji via loopback serta HTTPS. Terapkan API dan dashboard dari SHA yang sama agar status pengiriman tersedia di dashboard.
3. Jalankan skenario berlabel sintetis dengan transport `array` terlebih dulu. Pastikan delivery hijau kosong, kuning dan merah menjadi **SIMULATED**, serta pengulangan drain sehat tidak menggandakan pengiriman.
4. Jika uji SMTP nyata telah diotorisasi, tetapkan satu ID staf uji dan alamatnya melalui daftar privat. Konfirmasi alamat di luar aplikasi dan cocokkan dengan akun staf aktif. Terapkan konfigurasi SMTP dan buka gate smoke sementara. Gunakan `uat` array Compose dari runbook fondasi.

   ```bash
   "${uat[@]}" exec -T api php artisan telenapas:email-config-check
   "${uat[@]}" exec -T api php artisan telenapas:email-smoke STAFF_ID --confirm
   ```

   Pemeriksaan konfigurasi tidak membuka koneksi. Command kedua benar-benar mengirim satu uji tanpa data peserta jika gate mengizinkannya. Konfirmasi penerimaan pada kotak masuk yang diotorisasi. Tutup gate smoke setelah uji. Gunakan jadwal operator untuk drain satu batch, misalnya setiap menit setelah pemeriksaan konfigurasi lulus. Hindari mencampur worker versi lama dan baru.

   ```bash
   "${uat[@]}" exec -T api php artisan telenapas:drain-synthetic-notifications
   ```

5. Periksa status setelah asesmen fixture V2. Pastikan akun tidak berwenang tidak menerima pengiriman. Untuk kegagalan, gunakan ID redaksi dashboard berikut melalui trusted console. Untuk UNCERTAIN, hentikan worker yang mungkin masih berjalan, periksa bukti penerimaan dengan pengelola kotak masuk, lalu catat keputusan sebelum melakukan retry. Replay manual masih berisiko menggandakan pesan.

   ```bash
   "${uat[@]}" exec -T api php artisan telenapas:email-inspect DELIVERY_ID
   "${uat[@]}" exec -T api php artisan telenapas:email-retry DELIVERY_ID
   # Hanya untuk UNCERTAIN yang telah diperiksa.
   "${uat[@]}" exec -T api php artisan telenapas:email-retry DELIVERY_ID --accept-duplicate-risk
   ```

## Rollback

Matikan SMTP dan smoke, hentikan scheduler dan worker, blokir egress SMTP bila perlu. Pertahankan agar semua jalur outbound WhatsApp versi lama tetap berhenti dan flag lama nonaktif. Migrasi 19 dapat dibalik pada schema kosong. Jika ada percobaan atau bukti SMTP, simpan tabel dan kolom untuk audit. **Jangan jalankan worker email PR #37 terhadap outbox yang memuat delivery SMTP**, karena versi lama tidak memfilter kolom mode. Biarkan worker email berhenti saat memulihkan source/dashboard dan lakukan smoke API tanpa pengiriman. Tidak ada deploy atau uji Gmail nyata dalam PR ini.
