# PR-20 — UAT kalender dan Daily Assessment

## Persiapan Development/UAT

1. Terapkan migrasi aditif MySQL 8.4 di instance UAT terisolasi setelah backup
   dan review DDL. Perubahan kolom generated dapat membangun ulang tabel.
   Uji pada salinan sintetis untuk memeriksa waktu dan lock migrasi.
   Jangan jalankan rollback setelah tanggal tindakan tercatat. Migrasi down
   menolak penghapusan provenance bila telah digunakan.
2. Pair API, dashboard dan build Android yang mendukung kalender baru.
   Catat tanggal tindakan torakosentesis eksplisit pada enrollment peserta
   sintetis. Gunakan tanggal pulang yang berbeda untuk uji. Untuk peserta
   lama gunakan sumber yang berwenang; tanggal kosong memblokir kiriman baru
   sementara riwayat dan receipt lama tetap dapat dibaca.
3. Gunakan fixture synthetic UAT yang disiapkan untuk publikasi manual sesuai
   [PR #17](../../uat/PR-17.md). Gunakan role peneliti yang berwenang. Kandidat
   TN-RDR-001 tetap bahan review dan tidak digunakan sebagai instrumen aktif.
4. Jalankan skenario di bawah dan catat waktu WIB, commit, versi APK, UUID
   sintetis dan hasil. Verifikasi perangkat fisik serta prosedur reconnect/
   penyimpanan terenkripsi sebelum menyatakan UAT perangkat selesai.

## Matriks skenario

| ID | Pemeriksaan |
|---|---|
| DA-01/02 | Cocokkan Q01–Q08, urutan dan pilihan dari kandidat dengan sumber setelah DOCX tersedia. Uji bahwa paket review ditolak parser publikasi. Q02 runtime menunggu instrumen dan keputusan yang sah. |
| DA-03/04/05 | Pending kontrak Q04. Uji mandiri, bantuan dengan sumber pasien, ketidakmampuan menjawab dan status tidak berlaku. Tidak ada nilai NO buatan. |
| DA-06 | Kirim isian tanpa pilihan pada instrumen opsional sintetis. Pastikan jawaban dan tabel jawaban kosong, termasuk setelah exact replay. |
| DA-07/08/09/10 | Cocokkan catatan operator suhu, pembanding hari sebelumnya dan item gabungan. Uji Q07 hari 1 menunggu aturan; runtime evaluasi gejala tidak diaktifkan. |
| DA-11/12/13 | Buat tanggal tindakan berbeda dari tanggal pulang. Uji hari 0/1 dan hari 30/31 pada 23:59:59 dan 00:00:00 WIB. |
| DA-14/15 | Submit dua UUID pada tanggal yang sama dan satu UUID pada tanggal WIB lampau. Pastikan tepat satu entri. |
| DA-16/17/18 | Antrekan dari versi aktif hari yang sama, pulihkan jaringan, verifikasi receipt. Ulangi melintasi WIB midnight atau perubahan versi/hari, pastikan body tidak ditulis ulang dan rekonsiliasi. |
| DA-19/20 | Replay body asli, ubah body pada UUID sama, coba ulang karantina dan baca riwayat. Pastikan tidak ada duplicate write atau auto-release. |
| DA-21/22/23 | Uji konfirmasi/CAS peneliti, tolak role yang tidak berhak, verifikasi retrievability historis dan constraint immutable. |
| DA-24/25 | Bandingkan enrollment dashboard, profil Android, status API dan histori. Uji token, assignment, scope dan audit pada suite existing. |

Lihat [register keputusan dan gate publikasi](reconciliation.md). Simpan
hasil perangkat di catatan UAT terbatas. Nomor kontak pribadi dan data pasien
asli tidak diperlukan.
