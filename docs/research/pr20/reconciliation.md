# PR-20 — Rekonsiliasi keputusan dan kalender Daily Assessment

## Baseline dan sumber

Pada pemeriksaan, PR #19 adalah PR bernomor tertinggi dan `main` menunjuk
`427fe98`. PR #16 menerbitkan kandidat review, #17 menambah pengaman synthetic
UAT, #18 di main adalah fondasi Health-ITUES, dan #19 menambah Edukasi.
Review desain yang memakai label PR-18 diperiksa pada cabang
`feature/pr-18-researcher-design` commit `b159fcc`; cabang itu bukan baseline.
Editor review dan publikasi di main masih memakai alur PR #12/#15.

Checkout memiliki Daily Assessment dengan katalog per versi, CAS publikasi,
RBAC, audit, satu entri per tanggal WIB, UUID replay, dan antrean Android
terenkripsi dengan rekonsiliasi. Fondasi assignments dan pembacaan monitoring
tersedia. Belum ada aktivasi klasifikasi/notifikasi klinis dari Daily Assessment.
Health-ITUES memiliki katalog isi, preview baca-saja, dan tabel fondasi.
Kesenjangan utama: kalender memakai tanggal pulang; pengisi berupa satu enum
tanpa sumber jawaban; validasi hanya mendukung instrumen aktif saat menerima data.

Bukti baru yang dapat dibaca adalah ringkasan developer di lampiran teks.
`Jawaban_TeleNapas_RDR_Usulan_Isian_Biru.docx` **belum tersedia di workspace**.
Nomor TN-RDR-001, halaman, Lampiran A–E dan baris di bawah adalah penunjuk
yang dilaporkan, bukan hasil pemeriksaan tabel atau highlight. Baris fisik dan
warna belum dapat ditetapkan. DOCX Health-ITUES RDR-04 tersedia terpisah dan
bukan pengganti TN-RDR-001. Panduan dan jejak sumber awal ada di
[PR #16](../pr16/traceability.md).

## Matriks D16

| ID | Tanggapan yang dilaporkan dan penunjuk sumber | Substansi | Mapping teknis | Bukti terverifikasi | Gate publikasi dan sisa keputusan |
|---|---|---|---|---|---|
| D16-01 | TN-RDR-001, ringkasan bagian identitas/persetujuan dan E05/E06 | Tanggapan dilaporkan; proposal asli belum tersedia | Register bukti | Ringkasan saja | Terbuka. Verifikasi proposal, lampiran dan rujukan persetujuan. |
| D16-02 | Hlm. 3 Lampiran A, baris Q01–Q08 | Wording/opsi dilaporkan; status wajib belum ditetapkan | Kode, urutan, label pada kandidat | Ringkasan saja | Terbuka. Atribusikan opsi dan keputusan required per baris pada DOCX. |
| D16-03 | Hlm. 3 Lampiran A, baris nyeri dada Q02 | Tiga opsi dilaporkan, Tidak = tanpa nyeri dada | NONE / MILD_MODERATE / SEVERE | Ringkasan saja | Terbuka sampai sumber dan scope publikasi diperiksa. |
| D16-04 | Hlm. 4 Lampiran B, baris pengisi/sumber Q04 | Q04 tidak ditanya saat mandiri; jika dibantu, jawaban dari pasien; ketidakmampuan menjawab masih perlu aturan eksplisit | Proposal kontrak terpisah | Ringkasan saja | Terbuka. Operator dan sumber jawaban belum dapat dibedakan oleh API. |
| D16-05 | Hlm. 3 Lampiran A, baris Q06–Q08 | Dilaporkan suhu > 37.5°C, batuk dibanding hari sebelumnya, bekas tusukan tetap gabungan | Definisi disimpan untuk review, tanpa evaluasi klinis | Ringkasan saja | Terbuka. Asal aturan opsional hari 1 dan makna observasi sebagian belum dikonfirmasi. |
| D16-06 | Hlm. 5 Lampiran C, baris kalender/offline | Hari 0 tindakan, WIB, 30 hari, sekali sehari, tanpa jam tetap dan same_day_only dilaporkan | Kalender dan karantina tersedia | Ringkasan untuk keputusan; implementasi diuji terpisah | Terbuka untuk publikasi. Penerimaan versi lama dan koreksi menunggu desain terpisah. |
| D16-07 | Ringkasan baris versi, aktivasi dan otoritas | v1.0 setelah persetujuan, aktivasi resmi dan PENELITI_UTAMA dilaporkan | Endpoint existing CAS + konfirmasi | Ringkasan saja | Terbuka. Ref aktual, expiry atau keputusan tanpa expiry, tanggal efektif, scope dan bukti. |
| D16-08 | Hlm. 7 Lampiran E, baris skala/jadwal; RDR-04 bagian 1–2 | Isi sebelumnya dikonfirmasi melalui HITU-01. Skala 1–5 dilaporkan; hari 30 sesudah isian harian masih berkualifikasi | S01–S20 dan fondasi existing | DOCX RDR-04 untuk isi. Highlight TN-RDR-001 belum diperiksa | Terpisah. Label, mandatory, skor, missing, target, batas tutup, outcome dan readmission terbuka. |
| D16-09 | Ringkasan bagian bukti, termasuk E05/E06 | Arsip bukti lengkap belum tersedia | Pemetaan bukti pada kandidat | Ringkasan saja | Terbuka. Arsipkan DOCX dan lampiran secara terbatas dengan persetujuan riil. |

Saat DOCX tersedia, periksa format tabel pada halaman sebenarnya, warna teks,
highlight kuning, baris respons tambahan, placeholder yang tidak berubah dan
syarat eksplisit. Bandingkan dengan proposal/panduan dan tandai setiap atribusi
secara terpisah. Draft v0.1, status MENUNGGU, E05/E06 belum lengkap, serta
perbedaan tanggal identitas/persetujuan dilaporkan dalam ringkasan. Ketiadaan
tanda tangan sendiri tidak menghambat pekerjaan teknis. Pernyataan tentang
tanda tangan tidak menetapkan otorisasi publikasi.

## Kandidat dan kontrak lanjutan

[Kandidat Q01–Q08](daily-assessment.candidate.DO-NOT-PUBLISH.json) menjaga
urutan dan kata dari ringkasan. `NO`/`YES` untuk item biner dan
`NONE`/`MILD_MODERATE`/`SEVERE` untuk nyeri dada adalah mapping calon versi
baru. Kandidat PR #16 memakai Q1–Q8 dan TIDAK/YA. API memakai ID opsi yang
terikat ke versi. Kode dan nilai lama tetap terbaca dari versinya dan tidak
ditulis ulang. Semua flag required tetap `null`. Versi resmi, tanggal dan
approval reference tidak diisi.

`filled_by=PASIEN|KELUARGA` hanya memberi satu nilai global. Nilai itu belum
membuktikan apakah pasien mengisi mandiri, menggunakan bantuan, atau siapa
yang memberikan jawaban Q04. PR lanjutan perlu kontrak versi yang menyimpan
mode bantuan terpisah dan menetapkan cara mencatat sumber jawaban. Visibilitas
Q04 harus berasal dari kontrak itu. Mode mandiri menyembunyikan Q04. Bantuan
keluarga hanya membuka Q04 jika jawaban berasal dari pasien sesuai keputusan.
Jangan mengubah Q04 tersembunyi, kondisi tidak dapat menjawab, atau jawaban
kosong menjadi `NO`. Tetapkan perbedaan tidak berlaku dan tidak terjawab,
validasi API, fingerprint versi baru, penyimpanan, antrean lama dan proyeksi
historis dalam PR terpisah dengan tes kompatibilitas.

Q07 memerlukan keputusan hari pertama dan saat pembanding tidak tersedia.
Tidak dibuat baseline pengganti. Q06 mempertahankan operator ketat
`> 37.5°C` pada catatan calon instrumen. Q08 tetap satu item. Uji opsional
menggunakan instrumen sintetis tersendiri.

## Kalender, offline dan kompatibilitas

Enrollment menambah `tanggal_tindakan` secara eksplisit. API menghitung hari
dari tanggal tindakan dan tanggal server di Asia/Jakarta. Tanpa tanggal
tindakan, hari bernilai null dan POST baru ditolak. Form dashboard tetap
memisahkan tanggal pulang dan tindakan. Tanggal tindakan dapat dicatat untuk
peserta lama berdasarkan sumber yang sah, dan tidak bisa diubah setelah ada
entri berbasis tindakan. Migrasi tidak menebak/menyalin tanggal pulang.

Entri baru menyimpan snapshot tanggal tindakan dengan foreign key, dan MySQL
menghitung `hari_ke` dari snapshot tersebut. Entri lama dengan snapshot null
tetap dihitung dari tanggal pulang historis. Constraint hari 1–30, per tanggal
WIB, UUID dan audit tetap berlaku. Navigasi lama untuk modul lain tetap
menggunakan kalender legacy. Android lama perlu dipasangkan dengan API dan
APK yang mendukung kalender baru sebelum peluncuran UAT.

Saat tanggal WIB, hari penelitian, versi, atau kelayakan berubah, antrean
mempertahankan payload asli dan masuk rekonsiliasi. Lookup riwayat masih dapat
mengakui receipt yang sudah committed. Server menolak kiriman baru bertanggal
lain atau versi yang tidak aktif. Usulan versi selanjutnya harus menetapkan
grace policy, expiry, pemeriksaan provenance, konflik hari, audit dan
rekonsiliasi. Aturan koreksi/backfill berizin perlu review terpisah.

## Tindak lanjut terpisah

1. Dapatkan DOCX asli TN-RDR-001 dan lampiran sumber. Selesaikan verifikasi
   wording, opsi/required, dan bukti. Lakukan UAT sintetis secara independen.
2. PR kontrak Q04, sumber jawaban, dan keputusan pembanding Q07.
3. PR kebijakan versi offline/koreksi setelah keputusan peneliti. Pertahankan
   status karantina dan provenance pada setiap skenario.
4. PR monitoring setelah SOP. Ringkasan Lampiran D hlm. 6 menyebut rentang
   0–39, 40–69, 70–100; tanpa tindakan, WhatsApp staf, dan telepon UGD.
   Staf dan peneliti ditunjuk untuk penerimaan, peneliti untuk eskalasi.
   Nomor kontak dikelola di konfigurasi terbatas. Evaluasi sumber VAS,
   gejala vs VAS, delta, reassessment, trigger, waktu respons dan kegagalan
   delivery sebelum klasifikasi atau komunikasi. Handoff WhatsApp/dialer
   terpisah dari pengiriman atau panggilan.
5. PR Health-ITUES setelah label Likert, target, aturan missing/skor dan
   jadwal disahkan. Clinical Outcome dan readmission tetap terpisah.
