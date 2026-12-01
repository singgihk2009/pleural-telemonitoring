# Checklist perangkat dan bukti rilis

Gunakan build internal dari SHA yang tercatat dan akun sintetis yang disiapkan melalui [runbook](runbook.md). Simpan kredensial hanya di kanal privat. Isi hasil per skenario sebagai PASS, FAIL atau NOT VERIFIED dengan tanggal WIB, perangkat, versi Android dan build ID. Semua skenario fisik masih NOT VERIFIED pada penyusunan PR.

| Skenario | Hasil yang harus terlihat | Screenshot yang disimpan |
| --- | --- | --- |
| Instalasi dan autentikasi | Verifikasi SHA256, penandatangan, package dan versi. Pasang APK, masuk dengan akun sintetis, setujui pernyataan awal sesi, keluar dan coba tautan terlindungi. Dari akun kontrol tidak tersedia PIN. | Info aplikasi, beranda Hari 1. Jangan tangkap PIN. |
| Kalender | Hari 1, 15, 29, 30 sesuai tanggal pulang WIB. Hari 31 menutup Harian dan menyisakan riwayat/edukasi. | Beranda serta Riwayat. |
| Harian dan keluarga | Pada Hari 1 Q07 muncul dan opsional. Coba VAS 0, kosongkan gejala, review dan kirim. Pada Hari 15 pilih Keluarga dan isi Q04. Periksa bahwa receipt dan histori sama dengan dashboard. | VAS, Q07, review keluarga, receipt. |
| Offline | Buka status Harian perangkat online, putus jaringan, simpan offline, tutup dan buka aplikasi, lalu sambungkan kembali pada tanggal WIB yang sama. Pastikan UI belum mengklaim terkirim sebelum receipt. Cek satu baris di dashboard. Gunakan cohort lain untuk uji versi atau tanggal berubah. | Antrean offline, sinkronisasi dan satu baris histori. |
| Monitoring | Pakai tiga peserta tanpa entri untuk skenario Hijau (baseline 0, VAS 0 dan delapan pilihan negatif eksplisit), Kuning (baseline 0, VAS 25), Merah (VAS 70). Semua label harus menyebut simulasi. Peneliti mengonfirmasi dan melanjutkan follow-up. Perawat masuk dengan role sendiri dan gagal membuka endpoint khusus peneliti. | Ketiga level, antrean monitoring, tahap tindak lanjut. |
| VAS ulang | Periksa jadwal Kuning di aplikasi dan kirim VAS ulang setelah waktunya (+4 jam dari receipt). Pastikan observasi terpisah dan Harian tidak bertambah. | Jadwal dan receipt VAS ulang. |
| Notifikasi | Uji izin diberikan dan ditolak. Periksa inbox, tap rute target, status dibaca dan pengingat lokal. Ulangi untuk mengecek dedup dan logout. | Izin, inbox, rute setelah ketuk. |
| Kontak | Dengan nomor uji tim, buka WhatsApp dan dialer, uji fallback ketika WhatsApp tidak terpasang. Hentikan sebelum Kirim/Panggil. | Layar kontak dengan nomor disamarkan. |
| Edukasi | Buka katalog, rincian dan YouTube. Periksa link membuka aplikasi atau browser dan konten dapat ditampilkan. | Katalog dan detail. |
| Insiden | Kirim kejadian sintetis, cek receipt, histori dan review peneliti dengan label Belum diverifikasi. | Receipt dan dashboard insiden. |
| Health-ITUES | Day 29 belum eligible. Day 30 menampilkan 20 butir tanpa jawaban awal. Bandingkan peserta respons kosong dan parsial. Day 31 hanya mengikuti simulasi. | Day 29, form, receipt dan preview berlabel simulasi. |
| Luaran dan ekspor | Catat observasi untuk kedua kelompok. Periksa null dibanding 0. Unduh lima CSV dengan akun peneliti dan periksa audit serta penolakan pasien/perawat. | Review luaran dan pilihan CSV. Jangan tangkap secret atau log mentah. |

## Isian manifest setelah build berhasil

| Bukti | Isian operator |
| --- | --- |
| SHA Git app dan API | Catat SHA yang disetujui dan SHA runtime yang diverifikasi. |
| EAS project dan profil | `50efb1a3-5498-48e7-833c-dda406a3d9c9` · `uat` |
| APK | `id.telenapas.patient.uat` dan versionName konfigurasi `1.0.0`. Salin versionCode aktual dari APK. |
| Build ID dan tautan unduhan | Salin dari hasil EAS internal yang sukses. |
| Nama file, SHA256, signer | Catat hasil alat SDK dan checksum setelah unduh. |
| Perangkat dan sesi | Catat model, Android, hasil install, WIB, dan cakupan skenario yang benar-benar diuji. |
| Screenshot | Simpan dengan waktu, skenario dan build ID di penyimpanan internal. |

Rilis ini mendemonstrasikan fitur sintetis pada arsitektur yang sama. Fitur klinis operasional, pengiriman keluar, interpretasi resmi Health-ITUES dan definisi final luaran tetap menunggu keputusan yang sesuai.
