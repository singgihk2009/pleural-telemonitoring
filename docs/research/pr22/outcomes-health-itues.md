# Outcome penelitian dan Health-ITUES

## Outcome klinis kedua kelompok

P belum tersedia. Day 30 ±3, pengecualian rawat inap terencana dan aturan tindakan ulang sebagai event adalah kebutuhan yang disampaikan untuk ditelusuri ke sumber berlaku. V hlm. 12 dan S hlm. 2/4–5 memberi konteks desain. Rekaman tersedia melalui [model outcome](../../../apps/api/app/Models/Outcome.php) dan [rute API baca](../../../apps/api/routes/api.php), dengan tabel dasar pada [migrasi foundation](../../../apps/api/database/migrations/2026_11_03_000001_create_research_foundation.php). Formulir outcome, verifikasi dan pipeline analisis belum tersedia sebagai alur end-to-end pada dashboard.

| Sumber dan kebutuhan | Dampak gap dan penerimaan |
| --- | --- |
| V hlm. 12, intervensi/kontrol, pretest dan posttest | Enrollment menyimpan kelompok dan baseline. Aplikasi dan laporan harian berorientasi intervensi. Perlu workflow outcome yang sama bagi kedua kelompok dan akses penilai sesuai penugasan. Peneliti/metodolog sahkan pengukuran pre/post dan IT uji dua kohort tanpa membuka monitoring ke penilai. |
| S hlm. 2/5 dan V hlm. 12, follow-up 30 hari. Jendela ±3 dilaporkan, halaman P belum diketahui. | Kalender aktivitas harian belum menetapkan akses/form Day 30 ±3. Metodolog sahkan anchor, inklusivitas, waktu dan handling di luar jendela. IT uji batas tanggal pada dua kelompok. |
| S hlm. 4–5 dan V hlm. 12, A kenaikan VAS, B tindakan ulang, C kunjungan tak terencana karena sesak | Penyimpanan dasar outcome belum mengotomasi derivasi tervalidasi. A disebut ≥20 mm atau ambang protokol, B thoracentesis/drainase ulang, C kunjungan tak terencana. Metodolog sahkan sumber dan formula agregat. Uji A/B/C terpisah, gabungan dan bukti hilang. Alert tetap terpisah dari outcome. |
| S hlm. 5, V hlm. 12, readmission terencana/tak terencana dan tindakan ulang | Perlu event terhubung peserta lama, bedakan IGD, rawat inap, rencana dan sebab. Metodolog sahkan eksklusi dan periode, IT uji rawat terencana dikecualikan hanya pada variabel yang disetujui dan tindakan ulang tidak membuat peserta baru. |
| S hlm. 5, V hlm. 12, withdrawal/death/dropout | Status enrollment dasar tersedia. Tanggal terakhir observasi, alasan, censoring, missing dan perlakuan kematian belum menjadi kontrak analisis. Metodolog/peneliti sahkan definisi, IT uji ekspor missing versus negatif dan peserta berhenti. |
| S hlm. 5, V hlm. 12, penilai tersamar serta verifikasi medis | Role/pembatasan pembacaan dasar perlu diuji sebagai alur penilaian tersamar. Catat sumber laporan, waktu, status, petugas dan alasan koreksi. Penilai/pengelola data sahkan tampilan, IT uji tanpa alert, catatan perawat atau indikator kelompok yang membuka penyamaran. |

## Health-ITUES

H §1 adalah sumber substansi HITU-01. Bandingkan referensi wording dengan [katalog 1.0](../../../apps/api/resources/instruments/health-itues-v1.0.json). Rentang mapping adalah S01–S05 **Kualitas Dampak Sistem**, S06–S10 **Kualitas Informasi**, S11–S15 **Kemudahan Penggunaan**, S16–S20 **Kendali Pengguna dan Dukungan Tugas**. Pertahankan string persis termasuk placeholder literal `[Sistem/Aplikasi]`. S hlm. 6 memberi pengelompokan umum yang berbeda penamaannya. Perbandingan terhadap P masih menunggu sumber asli. Konfirmasi substansi tidak membuktikan validasi ilmiah independen.

| Sumber | Gap implementasi dan penerimaan |
| --- | --- |
| H §1–2, target | Beberapa item menyebut pekerjaan, layanan kesehatan dan administratif. Jangan menyimpulkan pasien, staf atau keluarga memenuhi target. Peneliti/metodolog tetapkan populasi, kelompok dan siapa yang boleh menjawab. IT uji status dan RBAC menurut target. |
| S hlm. 6, H §2 dan R Lampiran E dilaporkan, skala/required/missing | Skala 1–5 pada panduan memberi rentang, label resmi serta allowed values dan makna missing belum final. Peneliti konfirmasi seluruh mapping dan aturan kosong. IT uji missing versus jawaban rendah dan tolak nilai di luar spesifikasi. |
| S hlm. 6, H §2, scoring | Panduan menyarankan rata-rata item valid dan per area. Tidak ada kalkulasi scoring aktif. Metodolog sahkan pembalikan bila ada, denominator, ambang kelengkapan dan rounding. Uji contoh emas sebelum ekspor skor. |
| S hlm. 2/6, H §2, R Lampiran E dilaporkan, Day 30 | Ada status pasien review-only. Waktu buka, dependency isian harian, anchor, batas tutup dan offline belum diputuskan. Peneliti sahkan jendela. IT uji hari batas dan cegah submit hingga otorisasi. |
| G PR #18, versi dan ekspor | Katalog 1.0, migrasi penyimpanan, endpoint status/review dan dashboard tersedia. Submit dan ekspor jawaban penelitian belum menjadi kontrak aktif. Pengelola data/IT sahkan audit, pseudonimisasi dan versi item pada ekspor sintetis. Dataset usability dipisahkan dari outcome klinis. |
