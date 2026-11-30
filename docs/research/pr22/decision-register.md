# Register keputusan peneliti

Rujukan halaman dan batas bukti dijelaskan di [register sumber](source-register.md). Bukti teknis UAT sintetis menilai perilaku sistem dalam fixture. Kesesuaian etik untuk setiap butir tetap perlu diperiksa terhadap P yang berlaku dan amendemen terkait.

Klarifikasi lanjutan DA-01–04 memperbarui status D16-02–07 untuk instrumen harian. Semua butir opsional, sementara applicability dan sumber jawaban Q04 masih memerlukan keputusan. [Matriks terbaru](../daily-instrument/README.md).

## Provenance klarifikasi terbaru

Pengembang meneruskan jawaban eksplisit peneliti dalam permintaan pembaruan PR #22. CAL-01 dan CLN-01 merujuk protokol hlm. 16–17. SRC-01 mengonfirmasi dokumen tersebut sebagai protokol final. HITU-02 menambah aturan pengisian pasien pada substansi 20 item yang sebelumnya dikonfirmasi melalui HITU-01. Catat klarifikasi ini sebagai bukti keputusan substansi. PDF, bukti etik dan izin rumah sakit, tanggal berlaku administratif serta rekaman jawaban asli masih perlu ditautkan dari arsip terkendali.

| ID | Sumber tersedia dan keputusan | Mapping saat ini | Etik dan publikasi | Bukti/penerimaan dan penanggung jawab |
| --- | --- | --- | --- | --- |
| D16-01 | V dan S tersedia. SRC-01 mengonfirmasi P final. PDF dan R asli belum tersedia. | Register sumber diperbarui. | Identitas revisi dan bukti persetujuan belum diverifikasi. | Peneliti utama serahkan PDF, lampiran dan rujukan persetujuan terkendali. |
| SRC-01 | Peneliti mengonfirmasi P sebagai protokol final. | Register mencatat rujukan hlm. 16–17. | Nomor/tanggal persetujuan etik dan izin rumah sakit belum diverifikasi. | Arsipkan artefak yang sebenarnya. |
| D16-02 | V hlm. 6 dan S hlm. 3 tersedia. Wording R hlm. 3 dilaporkan. DA-01 menetapkan semua item opsional. | Kandidat R1 mempertahankan wording, kode dan urutan dengan `required=false`. | DO-NOT-PUBLISH. | IT uji definisi, missing dan urutan dengan paket sintetis. Sumber asli masih perlu dicocokkan. |
| D16-03 | V hlm. 6 berbeda antara tampilan dan usulan. Klarifikasi menetapkan Tidak, Ringan-sedang, Hebat. | Tiga opsi dipertahankan di kandidat R1. | Gate publikasi kandidat tetap berlaku. | IT uji opsi versi aktif. |
| D16-04 | R Lampiran B dilaporkan menetapkan hide saat mandiri. DA-02 mengizinkan observasi keluarga secara umum. | `filled_by` mencatat pengisi form. Kondisi dan sumber per-item belum didukung. | DO-NOT-PUBLISH hingga keputusan Q04 ditetapkan. | Peneliti nyatakan kapan Q04 tampil dan apakah keluarga boleh menjawab Q04 dari observasi. |
| D16-05 | R Lampiran A melaporkan definisi. DA-01/03 menetapkan Q07 tampil pada Hari 1 dan boleh kosong, Q08 tetap gabungan. | Q06–08 tetap pilihan opsional. Omit jawaban tidak diketahui. | Verifikasi definisi resmi sebelum publikasi. | IT uji Q07 Hari 1 dan missing terpisah. |
| D16-06 | CAL-01 mengonfirmasi tanggal pulang. | PR #23 menerapkan `discharge_v1`, same-day, replay historis dan karantina. | Kebijakan penerimaan terlambat dan koreksi tetap terbuka. | Peneliti/pengelola data sahkan cutover peserta aktif. |
| D16-07 | R versi/otoritas dilaporkan, bukti sumber belum lengkap. | Publikasi manual berotorisasi, CAS, immutable, receipt. | Kandidat tanpa nomor versi akhir dan referensi otorisasi aktual. | Peneliti utama tetapkan versi, efektif/expiry dan referensi. IT buktikan penolakan stale revision. |
| D16-08 | HITU-01 mengonfirmasi isi. HITU-02 mengonfirmasi pasien, 20 item opsional, label 1–5 dan null. | Mapping S01–S20 dan fondasi review teruji. | Jendela, koreksi dan sumber/mapping skor terbuka. | IT verifikasi review-only saat ini. Peneliti/metodolog tetapkan keputusan yang tersisa. |
| D16-09 | R E05/E06 dilaporkan. Arsip otorisasi belum diverifikasi. | Referensi, aktor, waktu dan definisi tersimpan. | Bukti aktual dan lampiran perlu diarsipkan dengan akses terbatas. | Pengelola data buktikan rujukan mengarah ke versi keputusan yang tepat. |
| CAL-01 / CAL-02 | Hari 0 tanggal pulang dikonfirmasi. Kebijakan keterlambatan dan cutover terbuka. | Koreksi PR #23 merged. | Bukti persetujuan formal tetap perlu verifikasi. | Uji legacy dan offline tersedia. [Rencana cutover](../discharge-calendar/README.md). |
| CLN-01 | Peneliti mengonfirmasi P hlm. 16–17 tetap berlaku tanpa perubahan. Transkripsi PDF masih perlu diperiksa. | Fondasi klasifikasi, alert dan follow-up. | Review-only. Missing, SOP staffing dan otorisasi aktivasi masih terbuka. | Klinisi/IT verifikasi matriks dan simulasi sebelum implementasi terpisah. [Spesifikasi](clinical-rules.md). |
| OUT-01 / DATA-01 | V hlm. 12, S hlm. 4–5, klaim P tentang jendela dan kelompok. | Model baca dan kamus ekspor draf. | Definisi, role penilai dan minimisasi ekspor perlu keputusan. | Metodolog, penilai dan pengelola data menyetujui event, verifikasi dan data dictionary. [Gap](outcomes-health-itues.md). |
| HITU-02 | Pasien, semua item ditampilkan dan opsional, raw integer 1–5 atau null, tanpa default. | Review versi isi. | Jendela, koreksi dan scoring masih terbuka. | IT uji jawaban mentah, wording, missing dan gate. [Gap](outcomes-health-itues.md). |
| EDU-01 | S hlm. 2/7 dan katalog PR #19. | Teks ringkas dari API, tautan eksternal. | Hak konten, revisi kanonik dan kebutuhan cache teks terbuka. | Peneliti/pemilik hak menyetujui materi serta cakupan offline. IT uji tiap tipe tautan. [Inventaris](implementation-gaps.md). |
