# PR-30 — Rilis Android TeleNapas untuk UAT Desember 2026

Basis integrasi adalah main `bad1692`, setelah PR #26–29. Profil `uat` sekarang membuka fitur sintetis dan memeriksa profil API serta flag Health-ITUES sebelum pertukaran PIN atau pemulihan sesi. Login APK menerima kode berprefiks `SYN-UAT-`. Riwayat, edukasi, laporan kejadian, dan kontak tetap terjangkau setelah Hari 30. Formulir Harian tetap mengikuti kelayakan server. Mockup gejala yang tidak dirutekan dihapus karena formulir dinamis sudah tersedia.

## Inventaris fitur

| Layar atau tindakan | Implementasi dan uji | Konfigurasi agar tersedia dalam UAT | Pembatas atau verifikasi tersisa |
| --- | --- | --- | --- |
| Login, pemulihan sesi, pernyataan awal, logout | API Laravel, token tersimpan di SecureStore, pernyataan awal berlaku selama sesi. Jest dan smoke login/logout lulus. | Profil API sintetis dan PIN dikeluarkan peneliti. | Pernyataan layar tidak menggantikan consent penelitian. Uji upgrade dan restart perangkat diperlukan. |
| Beranda, aksesibilitas, riwayat | Discharge Day 0 dengan tanggal WIB. Riwayat baca API dan menu tetap tersedia setelah Day 30. Tes kalender dan riwayat lulus. | Peserta intervensi aktif dengan tanggal pulang. | Uji pergantian WIB dan deep link di perangkat. |
| Isi Harian, VAS, Q01–Q08, pasien atau keluarga | Formulir dinamis, review, kirim, receipt dan histori API. Smoke VAS 0/25/70, jawaban negatif eksplisit dan jawaban kosong, serta `KELUARGA` lulus. | Peneliti mempublikasikan mirror instrumen sintetis melalui API secara eksplisit. | Pasien satu entri Harian per WIB; hari 1–30. |
| Draf lokal dan relai setelah reconnect | Antrean terenkripsi, receipt persis, replay UUID, dan karantina tetap memakai implementasi sebelumnya. Jest lulus; replay HTTP lulus. | Buka formulir saat online sebelum memutus jaringan. | Restart aplikasi, reconnect dan receipt pada perangkat fisik belum diuji. |
| Umpan balik, VAS ulang, dashboard monitoring | Klasifikasi simulasi, penjadwalan dan histori. Smoke Hijau/Kuning/Merah, jadwal ulang dan konfirmasi staf lulus. Tes API mencakup pengiriman ulang pada waktunya, audit dan konflik. | `TELENAPAS_SYNTHETIC_MONITORING=true` dan `VITE_SYNTHETIC_MONITORING=true`. | SOP operasional dan aturan klinis final belum diverifikasi. Jalur simulasi dashboard hanya untuk peneliti; perawat tetap memakai scope penugasan existing. |
| Kotak masuk, izin, pengingat dan navigasi dari notifikasi | Inbox API, status baca, jadwal lokal Android dan rute terdaftar. Smoke inbox baca dan Jest lulus. | `TELENAPAS_SYNTHETIC_COMMUNICATION=true`, Android 13+ izin pengguna. | Pengantaran native belum diuji. Push jarak jauh tidak dikonfigurasi. |
| Hubungi perawat/peneliti, WhatsApp, dialer, 119 | Direktori terlindungi, buka intent eksplisit, fallback dialer; 119 meminta konfirmasi. Jest intent dan smoke direktori lulus. | Nomor uji dikendalikan tim melalui konfigurasi runtime privat. | Intent aktual perlu Android. Hentikan sebelum menekan Kirim/Panggil pada demo. |
| Edukasi dan tautan YouTube | Katalog versi, detail, pengelolaan draf, publikasi eksplisit dan pembukaan link. Smoke metadata YouTube lulus. | Publikasi materi sintetis lewat API staf. | Playback, ketersediaan jaringan dan aplikasi YouTube perlu diuji. |
| Lapor kejadian dan dashboard review | Formulir IGD/rawat inap/tindakan ulang, receipt, histori, audit dan review. Smoke kirim dan review lulus. | Flag komunikasi pada API dan `VITE_SYNTHETIC_COMMUNICATION=true` pada dashboard. | Status awal belum diverifikasi. Verifikasi resmi memerlukan prosedur yang disetujui. |
| Formulir akhir dan review mentah | 20 item asli, semua optional, Day 30 dan sesudahnya hanya bila koleksi sintetis aktif. Smoke Day 29 ditolak, Day 30 respons kosong tersimpan. | `TELENAPAS_HEALTH_ITUES_COLLECTION=true` pada profil sintetis. | Tanggal tutup operasional menunggu keputusan. |
| Dashboard penerimaan peserta | Login staf, daftar/pencarian, kelompok, enrollment, edit, penguncian riwayat, kontak terenkripsi, issue/reset/revoke PIN dan riwayat Harian. Uji RBAC/studi lulus. | Akun peneliti dan peserta yang lolos guard. Kontrol tanpa login pasien. | UI peneliti tidak memberikan peran kepada perawat; administrator membuat akun lewat CLI existing. |
| Dashboard instrumen, edukasi dan monitoring | Builder/review/publikasi CAS, lifecycle edukasi, acknowledgement dan eskalasi simulasi. Smoke API dan tes relevan lulus. | Peneliti, otorisasi publikasi eksplisit, flag simulasi. | Kandidat klinis tidak diaktifkan oleh rilis. Eskalasi sintetis tidak mengirim notifikasi keluar. |
| Dashboard luaran, analisis dan CSV | VAS Day 30, observasi readmission dua kelompok, pratinjau sintetis Health-ITUES dan lima CSV berpseudonim dengan audit. Smoke luaran, ekspor, dan penolakan akses pasien lulus. | `VITE_SYNTHETIC_RESEARCH=true`, API isolated dan peran peneliti. | Scoring penelitian, definisi A/B/C, periode readmission, dan verifikasi luaran masih menunggu keputusan. |

Endpoint publik yang dipakai rilis adalah health dan profil sintetis. API autentikasi, partisipan, asesmen, edukasi, komunikasi, monitoring, Health-ITUES, enrollment dan ekspor memakai kontrak yang ada. Rute teknis/operasional di luar fitur pasien tidak berubah. [OpenAPI](../../api/openapi.yaml)

## Bukti aktual dan batas rilis

| Butir | Hasil |
| --- | --- |
| Node dan pnpm lokal | Node 24.22.3 dan pnpm 10.28.2. EAS tetap dipin ke Node 24.19.0 dan pnpm 10.28.2. |
| Tes | Laravel MySQL 269 lulus, 4 tes opt-in dilewati. Android Jest 202 lulus. Dashboard Vitest 95 lulus. |
| Build dan spesifikasi | OpenAPI, lint, typecheck, dashboard standar dan UAT, serta ekspor JavaScript Android dengan profil release lulus. |
| Smoke HTTP | Stack MySQL/Laravel sintetis lokal. Empat hari pasien, kontrol, login perawat dan pembatasan peran, VAS/keluarga, replay, ketiga level monitoring, jadwal VAS ulang dan acknowledgement, inbox, insiden, edukasi, Health-ITUES, luaran, CSV dan RBAC lulus. |
| Endpoint eksternal | Belum diverifikasi. Proxy Cloud mengembalikan HTTP 403 saat membuat tunnel HTTPS ke domain target. |
| EAS build ID, URL, fingerprint, versionCode, SHA256 | Belum tersedia. EAS CLI melaporkan `Not logged in` dan tidak ada perangkat Android yang terhubung. Tidak ada artefak native dari PR ini. Metadata konfigurasi menetapkan versionName `1.0.0`, package `id.telenapas.patient.uat`, proyek `50efb1a3-5498-48e7-833c-dda406a3d9c9`. |
| Instalasi perangkat dan APK memanggil API | NOT VERIFIED. Ekspor JavaScript bukan bukti instalasi atau penandatanganan. |
| Screenshot dan rekaman layar | Belum diambil. Ikuti [checklist perangkat](device-checklist.md). |

[Runbook VM, build dan rollback](runbook.md) · [Checklist perangkat dan bukti rilis](device-checklist.md)
