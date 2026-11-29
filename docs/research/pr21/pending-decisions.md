# PR-21 — Register keputusan peneliti

Gunakan [matriks D16 PR #20](../pr20/reconciliation.md) sebagai referensi
penunjuk halaman. Lampiran TN-RDR-001 asli dan kuesioner pelengkap yang
disahkan belum tersedia untuk pemeriksaan. Warna biru pada draft diperlakukan
sebagai rekomendasi. Angka/aturan yang muncul pada ringkasan atau fixture
tidak memberi otorisasi klinis atau publikasi.

| Kategori | Topik | Bukti yang ada | Keputusan atau tindak lanjut |
|---|---|---|---|
| Terkonfirmasi dengan sumber | Health-ITUES HITU-01, substansi | Konfirmasi developer dan DOCX RDR-04 yang tersedia. SHA-256 DOCX cocok dengan katalog versi 1.0. | Pertahankan S01–S20, empat subskala, wording dan `[Sistem/Aplikasi]`. Persetujuan isi tidak membuktikan validasi ilmiah independen. Gambar asli belum dicocokkan. |
| Terverifikasi secara teknis | Kalender Daily Assessment | Ringkasan developer merujuk TN-RDR-001 Lampiran C, commit #20 dan hasil uji. | Hari 0 tindakan, 1–30, WIB, satu HARIAN per tanggal dan same_day_only tersedia untuk UAT sintetis. Bukti DOCX/protokol tetap menunggu verifikasi. |
| Pending peneliti | D16-01/02/03/05, sumber Q01–Q08 | Kandidat berdasarkan ringkasan, bukan hasil pemeriksaan highlight DOCX. | Lampirkan TN-RDR-001, proposal sumber, identifikasi baris disetujui, required per item, opsi Q02 dan pembanding Q07 Hari 1. Konfirmasi arti observasi sebagian Q08. |
| Pending peneliti dan kontrak | D16-04, pengisi dan sumber Q04 | Ringkasan membedakan mandiri dan dibantu. Enum global pengisi belum merepresentasikan sumber jawaban. | Konfirmasi keadaan jawaban pasien ketika dibantu, kapan Q04 berlaku, dan cara memberi kode pada tidak dapat menjawab. Rancang versi kontrak dan migrasi terpisah. |
| Administratif dan publikasi | D16-07/09 | CAS, audit dan receipt immutable tersedia. Kandidat belum publishable. | Bukti/ref persetujuan aktual, waktu efektif, expiry, scope, kewenangan dan arsip sumber terbatas. Jangan inventarisasi kontak pribadi di repository. |
| Rekomendasi teknis | Koreksi, perubahan versi dan ekspor | Replay identik dan karantina existing. Dictionary ekspor masih draft. | Tetapkan siapa dapat koreksi dan kebijakan versi lama sebelum mengubah gate queue. Sahkan scope/pseudonim dan definisi missing sebelum implementasi ekspor. |
| Blocker klinis/metodologis | Monitoring dan follow-up | Sumber ringkasan saja. Tidak ada rollout rule klinis. | Konfirmasi SOP, sumber VAS, gejala dan prioritas, delta, interval reassessment, kontak/routing/delivery failure, readmission, outcome dan response time. |
| Blocker Health-ITUES | HITU-02–06 | Register existing dan RDR-04. Likert 1–5 disebut di ringkasan TN-RDR-001. | Konfirmasi label dan mapping skala, target, wajib/missing, rumus dan validasi, jadwal buka/tutup, koreksi serta otorisasi ekspor. Jangan aktivasi Hari 30 berdasar usulan berkualifikasi. |
| Pending konten edukasi | EDU-01–04 | Fixture sumber draft dan laporan #19. | Review deskripsi, cakupan video EDU-02, tujuan kanonik EDU-04 dan referensi persetujuan. |
| Dapat berjalan independen | UAT struktur dan operasi | Main CI dan tes synthetic. | Rehearsal backup, kalender, RBAC, PIN, antrean, read-only Health-ITUES dan alur katalog dengan fixture yang sah di UAT. |

[HITU readiness](../health-itues/readiness.md) · [Panduan edukasi](../../uat/patient-education.md) · [Draft data dictionary](research-data-dictionary-draft.md)
