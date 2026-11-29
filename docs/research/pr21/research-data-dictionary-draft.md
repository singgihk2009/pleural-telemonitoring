# Domain data riset — usulan dictionary ekspor

Status draft. Audit merujuk migrasi pada `597da99` dan schema MySQL sintetis
lokal. Repository memiliki model/kontrak baca terotorisasi. Pemilihan
dataset, penerima dan cara publikasi ekspor membutuhkan review.
[Cakupan schema awal](../../database/data-dictionary-v1.0.md) dan
[perubahan kalender](../pr20/reconciliation.md) menjelaskan provenance.

## Kandidat dataset

| Grain | Nama kolom kandidat | Sumber dan semantik | Perlakuan yang perlu disahkan |
|---|---|---|---|
| Satu peserta | `participant_key`, `study_group`, `participant_status` | Surrogate dari `responden.id`, `kelompok`, `status`. `responden.kode` adalah kode studi unik yang tetap dapat tertaut ke subjek. | Tentukan pseudonim stabil, penggunaan kode studi asli, pembutaan kelompok dan periode snapshot. |
| Satu peserta | `procedure_date_wib`, `discharge_date_wib` | `responden.tanggal_tindakan` nullable, `tanggal_pulang` terpisah. | Tetapkan ekspor tanggal absolut atau hari relatif, timezone dan aturan perlindungan tanggal. Nilai null berarti tanggal tindakan belum dicatat. |
| Satu peserta | `baseline_vas_mm` | `responden.vas_baseline_mm`, integer 0–100 mm. | Validasi definisi sumber baseline; hindari delta atau klasifikasi turunan. |
| Satu entri | `assessment_key`, `participant_key`, `assessment_date_wib`, `study_day`, `entry_kind` | Pseudonim dari `entri_harian.id`; tanggal `tanggal_wib`, `hari_ke`, `tipe` HARIAN/ULANG. | Definisikan inklusi ULANG historis, rentang cohort, snapshot dan unit analisis. |
| Satu entri | `calendar_basis`, `procedure_date_snapshot_wib`, `discharge_date_snapshot_wib` | `entri_harian.tanggal_tindakan` non-null → tindakan, null → kalender pulang historis. `tanggal_pulang` tetap dipertahankan untuk riwayat. | Pastikan analis memisahkan kedua basis. Jangan hitung ulang hari lama dari tanggal tindakan peserta saat ini. |
| Satu entri | `vas_mm`, `filled_by` | VAS integer 0–100, 0 adalah observasi sah. `diisi_oleh` PASIEN/KELUARGA adalah nilai global operator. | Konfirmasi penggunaan indikator pengisi. Jangan infer bantuan/kepemilikan jawaban Q04. |
| Satu entri | `device_created_at_utc`, `server_received_at_utc`, `instrument_version` | `dibuat_di_perangkat_pada` dilaporkan perangkat, `diterima_server_pada` oleh server, keduanya UTC. Versi melalui `assessment_setting_id → pengaturan.versi`, nullable untuk legacy. | Konfirmasi presisi dan pergeseran waktu. Jangan ekspor fingerprint internal atau menyimpulkan waktu offline hanya dari selisih timestamp. |
| Satu jawaban yang tercatat | `assessment_key`, `question_code`, `option_value`, `question_label`, `option_label` | `jawaban_gejala` dihubungkan dengan `entri_harian.id` dan `symptom_options`. Label hanya dari versi yang terhubung dan opsi yang cocok. | Nilai mentah tetap kode versi sumber, label nullable ketika provenance tidak tersedia. Jangan menerapkan label versi aktif sekarang kepada histori. |
| Satu versi dan opsi | `instrument_version`, `question_code`, `required`, `label`, `option_value`, `option_label`, `effective_at_utc`, `expires_at_utc` | `pengaturan.nilai_json`, `symptom_options`, `instrument_publications` bila ada. | Sahkan daftar variabel dan akses approval reference. Jangan mengarang receipt dan expiry untuk record lama. |
| Satu tindakan follow-up, jika diotorisasi | `follow_up_key`, `linked_alert_key`, `action_at_utc`, `decision_code`, `repeat_vas_mm` | `tindak_lanjut` terhubung ke `peringatan` dan `follow_up_options`. `vas_ulang` nullable. | Sahkan populasi, makna kategori, keterkaitan analisis dan hak akses. Jangan ekspor `hasil_asesmen` terenkripsi atau identitas staf secara default. |

## Missing dan provenance

Absennya baris HARIAN berbeda dari entri yang memiliki VAS 0. Absennya baris
jawaban berbeda dari `NO`, `Tidak` atau nilai katalog biner mana pun. Karena
kontrak sekarang belum membedakan semua alasan absen, keluaran awal
mempertahankan observasi apa adanya. Jika dibutuhkan grid pertanyaan, buat
berdasarkan versi yang terkait dan gunakan indikator misalnya
`NOT_RECORDED` yang disetujui. Status `NOT_APPLICABLE`, hari di luar periode,
draft lokal, karantina dan kegagalan sinkronisasi tidak boleh ditebak dari
ketiadaan baris. Draft/karantina tidak tersedia pada dataset server.

## Batas data dan metode

Default usulan: tanpa kontak, teks bebas, PIN, token, fingerprint submission,
alamat, identitas staf, approval evidence mentah, dan log audit. UUID data
sumber perlu pseudonim jika distribusi di luar tim berizin. Simpan mapping
pseudonim secara terbatas. Gunakan manifest versi, tanggal ekstraksi dan filter
cohort saat implementasi disetujui. Review retensi, audit ekspor, minimisasi
dan pemisahan kunci. Tidak ada derivasi variabel outcome, skoring Health-ITUES,
readmission, kategori gejala, warna, atau kepatuhan. Tabel outcome, usability,
klasifikasi dan event delivery merepresentasikan struktur penyimpanan, sehingga
definisi dan kelengkapan data belum dapat disimpulkan.
