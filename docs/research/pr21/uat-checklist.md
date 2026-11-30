# PR-21 — Checklist UAT Android dan dashboard

Gunakan akun dan peserta sintetis, pada environment yang telah diverifikasi
terisolasi. Catat SHA API/dashboard, versi dan SHA APK, schema,
waktu Asia/Jakarta, langkah, hasil aktual, dan bukti yang dimasker.
Gunakan status PASS, FAIL, BLOCKED atau NOT VERIFIED per skenario.
Laporan otomatis terpisah ada di [regression-report.md](regression-report.md).

| ID | Langkah di UAT | Hasil yang diharapkan |
|---|---|---|
| U21-01 | Periksa TLS, SHA rilis, `/up`, `/api/v1/health`, halaman dan aset dashboard. | Host/waktu sesuai change record, API terhubung ke schema UAT, tanpa kebocoran stack trace. |
| U21-02 | Login peneliti; ulangi dengan pasien, assessor, IT dan akun dicabut pada rute yang dibatasi. | Scope role berlaku dan audit terbatas. Tidak ada data peneliti pada akses pasien. |
| U21-03 | Daftar peserta dan edit dengan tanggal pulang berbeda dari tanggal tindakan. Coba edit dari dua sesi. | Kedua tanggal tersimpan terpisah, CAS menolak editor stale, kontak tetap scope sesuai role. |
| U21-04 | Terbitkan PIN sintetis, login Android, reset, login ulang, cabut. Coba gunakan bearer lama. | PIN ditangani privat, PIN lama/token lama gagal, akun/antrean lain tidak tampil. |
| U21-05 | Uji peserta Hari 0, 1, 30, 31 dan tanpa tanggal tindakan. Bandingkan layar dengan status API. | Kiriman baru hanya Hari 1–30 dengan instrumen yang berlaku. Tanggal kosong membuat `study_day` null. |
| U21-06 | Uji tepat sebelum dan setelah tengah malam WIB dan kiriman tanggal lama. | Server beralih tanggal WIB, backdate ditolak, dan tidak memindahkan draf. Untuk rehearsal, gunakan clock harness terisolasi atau jadwalkan pengujian pada batas waktu; jangan ubah clock host bersama. |
| U21-07 | Buat satu record legacy di rehearsal, migrasikan, ambil receipt lama dan catat tanggal tindakan sah; kirim entri baru. | Hari/provenance historis tetap. Tanggal tindakan terkunci setelah entri berbasis tindakan. |
| U21-08 | Gunakan instrumen sintetis yang disetujui khusus UAT melalui alur manual existing. Isi VAS 0, jawaban wajib, kosongkan pilihan opsional, review dan kirim. | Nol tersimpan sebagai nilai; opsi kosong tidak menjadi NO; UI berhasil hanya setelah receipt exact. |
| U21-09 | Rekam UUID sintetis; replay body identik, body berubah, dan UUID berbeda pada hari yang sama. | Replay 200 dengan receipt sama, konflik 409 untuk perubahan/duplikasi, satu entri dan satu audit sukses. |
| U21-10 | Muat instrumen, aktifkan mode pesawat, simpan antrean, tutup proses Android, buka kembali dan pulihkan koneksi pada hari yang sama. | Status pending tetap ada. Verifikasi receipt server dan satu entry pada dashboard, tanpa plaintext di bukti. |
| U21-11 | Ulangi dengan versi, tanggal WIB atau hari penelitian berbeda sebelum send. Simulasikan kehilangan respons dan pemulihan receipt melalui histori. | Payload/versi/tanggal/UUID tetap; perubahan mengarantina. Exact history boleh memberi receipt. Record tidak dikirim ulang otomatis dari karantina. |
| U21-12 | Impor topik edukasi draf di UAT. Publish dan arsipkan fixture yang sudah ditinjau; cek perangkat dengan dan tanpa aplikasi YouTube dan coba offline. | Android hanya melihat versi publik. Link HTTPS diteruskan, video hanya untuk URL sah, fallback dan kembali bekerja. Draft tetap tersembunyi. EDU-04 menunggu URL kanonik yang diperiksa. |
| U21-13 | Review Health-ITUES sebagai peneliti dan buka status Android dari akun sintetis. | Review 20 item sesuai katalog dan audit. Pengiriman/scoring/ekspor tetap tertutup. Preview hanya dalam konfigurasi synthetic UAT yang sesuai. |
| U21-14 | Tinjau entri, jawaban, versi historis, provenance dan scope contoh ekstraksi. | Hasil sesuai sumber historis; draft dictionary tidak menciptakan endpoint atau data export operasional. |
| U21-15 | Konfirmasi status sebelum melanjutkan ke rilis berikutnya. | Hasil perangkat dan akun peneliti tersedia, tidak ada regresi/blocker tak tercatat, keputusan terpisah tidak dianggap selesai. |

Aktivasi instrumen klinis tetap menunggu [keputusan](pending-decisions.md).
Perangkat fisik, UAT bersama peneliti, dan host target tidak diuji dalam PR ini.
[Lihat langkah persiapan administrator](deployment-runbook.md).
