# Health-ITUES — register keputusan dan UAT

## Keputusan

| ID | Status | Keputusan atau bukti yang dibutuhkan |
|---|---|---|
| HITU-01 | Substansi dikonfirmasi | RDR-04 bagian 1–2, 20 pernyataan dalam empat subskala. Empat screenshot dirujuk; file asli belum diterima untuk pencocokan. Persetujuan disampaikan oleh developer. |
| HITU-02 | Dikonfirmasi | Target responden adalah pasien. Pertahankan semua 20 pernyataan asli, termasuk placeholder literal pada versi yang dikonfirmasi. |
| HITU-03 | Dikonfirmasi | Seluruh item tampil dan opsional. Simpan integer 1–5 atau null untuk jawaban kosong. [Label jawaban](../pr22/outcomes-health-itues.md#health-itues). |
| HITU-04 | Sebagian dikonfirmasi | [Band interpretasi peneliti](../pr22/outcomes-health-itues.md#referensi-interpretasi-peneliti) dicatat melalui klarifikasi PR #24. Rumus total/subskala, reverse scoring, minimum valid, pembulatan dan aturan missing untuk skor tetap terbuka. |
| HITU-05 | Sebagian dikonfirmasi | Klarifikasi PR #24 menetapkan buka mulai Hari 30 setelah tanggal pulang. Tanggal tutup, pengiriman ulang/koreksi, dan bukti otorisasi versi tetap terbuka. |
| HITU-06 | Terbuka | Otorisasi penyimpanan dan ekspor respons, relasi identitas berdasarkan target, pseudonim, variabel ekspor, penerima, retensi dan audit. |

Bukti isi tidak menetapkan validasi ilmiah independen. Outcome klinis,
readmission dan Daily Assessment mengikuti keputusan dan kontrak masing-masing.

## Fondasi dan batas operasi

[Kontrak respons pasien](patient-contract.md) menjelaskan gate aktivasi, jendela Hari 30, proyeksi mentah untuk peneliti, provenance dan perilaku retry. Kode status menggunakan tanggal pulang dan WIB. Data lama tanpa tautan peserta tetap berada pada penyimpanan lama. Skor, unduh massal, penutupan dan koreksi operasional masih menunggu keputusan.

## UAT sintetis

| Skenario | Harapan |
|---|---|
| Review peneliti | Login staf sintetis dengan role peneliti, buka Health-ITUES, cocokkan S01–S20 dan empat kelompok dengan DOCX. Audit review tercatat. |
| RBAC | Pasien, IT dan kombinasi peneliti+IT tidak membuka endpoint review. Status pasien biasa tidak berisi preview. |
| Android UAT terisolasi | Login peserta sintetis. Cocokkan susunan, wording literal, ukuran font besar dan pembaca layar. Uji formulir aktif pada Hari 30 dan kondisi penutupan pada kontrak pasien. |
| Penyimpanan teknis | Pada schema disposable, uji FK versi, idempotency key dan trigger immutable memakai payload sintetis. Migrasi tidak mengisi registry atau respons. |
| UAT lanjutan setelah keputusan | Uji pilihan dan missing, kelayakan dan jadwal, receipt/replay, audit transaksi, skoring manual dan ekspor sesuai RBAC. |

Gunakan [runbook UAT](../../uat/PR-17.md) untuk isolasi database dan peserta
sintetis. UAT Health-ITUES tidak memerlukan publikasi Daily Assessment.
