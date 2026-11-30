# Kandidat Daily Assessment setelah klarifikasi peneliti

Baseline `7ccc2ed` mencakup koreksi kalender dan receipt historis PR #23. Klarifikasi pada permintaan ini diteruskan oleh developer sebagai keputusan substansi. DOCX asli TN-RDR-001, protokol dan bukti persetujuan formal tetap mengikuti status verifikasi pada [register sumber PR #22](../pr22/source-register.md). Paket ini berstatus **DO-NOT-PUBLISH**. [Kandidat revisi R1](daily-assessment.candidate.DO-NOT-PUBLISH.json).

## Matriks keputusan

| ID | Klarifikasi dan rekonsiliasi | Implementasi atau keputusan terbuka |
| --- | --- | --- |
| DA-01 / D16-02 | Semua Q01–Q08 opsional. Katalog tetap berisi delapan item. Q07 tampil pada Hari 1 dan boleh kosong. | Pertahankan urutan dan wording kandidat TN-RDR-001 PR #20. `required=false` untuk tiap item. Jangan membuat jawaban pembanding untuk Hari 1. |
| DA-02 / D16-04 | Keluarga boleh menjawab dari pengamatan sendiri. TN-RDR-001 Lampiran B yang dilaporkan PR #20 menyebut Q04 tersembunyi bila pasien mengisi mandiri dan membatasi sumber jawaban saat dibantu. | `filled_by` tetap mencatat pengisi formulir. Izin pengamatan keluarga tidak secara eksplisit membatalkan aturan sembunyi Q04 atau menetapkan apakah izin tersebut mencakup Q04. |
| DA-03 / D16-03, D16-05 | Q02 Tidak / Ringan-sedang / Hebat. Q08 tetap satu butir gabungan. Jawaban tidak diketahui boleh ditinggalkan kosong. | Pertahankan label dan pemetaan yang ada. Tidak menambah pilihan klinis, pengukuran, operator atau aturan untuk jawaban atas sebagian observasi Q08. |
| CAL-01 / D16-06 | Protokol final berlaku. Hari 0 tanggal pulang. | PR #23 tetap menetapkan `discharge_v1`, WIB, Hari 1–30 dan penerimaan pada tanggal yang sama. Versi instrumen dan kalender tetap terpisah. |
| DA-04 / D16-07, D16-09 | Publikasi tetap tindakan peneliti berwenang yang eksplisit. | Prefix `DO-NOT-PUBLISH-` adalah versi review yang ditolak endpoint publikasi. Kandidat dapat dipreview tanpa referensi persetujuan atau jadwal buatan. |

## Mapping versi review DO-NOT-PUBLISH-DA-R1

| Urutan | Kode | Nilai/label |
| --- | --- | --- |
| 1, 3–8 | Q01, Q03, Q04, Q05, Q06, Q07, Q08 | `NO` = Tidak, `YES` = Ya |
| 2 | Q02 | `NONE` = Tidak, `MILD_MODERATE` = Ringan-sedang, `SEVERE` = Hebat |

Wording lengkap ada di JSON. API menerima ID opsi dari definisi yang sedang aktif. Kode nilai di atas terikat pada pertanyaan dan versi, dengan label historis dibaca dari definisi immutable. Pilihan negatif harus dipilih eksplisit. Item opsional yang tidak dijawab disimpan sebagai absennya row jawaban. `answers: []` diperbolehkan bila semua item opsional. Tidak ada opsi `UNANSWERED`, `UNKNOWN` atau `NOT_APPLICABLE`. Bila nanti diotorisasi, dua status terakhir memerlukan definisi terpisah. VAS dan identitas pengisi tetap diperlukan oleh API.

## Q04 dan pengisi

Kontrak saat ini merekam siapa yang mengisi formulir. Gunakan `KELUARGA` ketika keluarga mengisi, termasuk berdasarkan pengamatan sendiri. `PASIEN` merekam pasien sebagai pengisi. Pada isian dibantu, metadata form ini tidak menentukan sumber jawaban tiap butir atau membedakan dikte pasien dari observasi keluarga.

Untuk membuka publikasi, peneliti perlu menjawab dua hal. Apakah Q04 tampil opsional bagi pasien mandiri atau tetap tersembunyi? Bila keluarga membantu atau mengisi, apakah Q04 boleh dijawab dari observasi keluarga atau hanya dari jawaban pasien? Jika visibilitas tergantung mode atau sumber per item harus dicatat, gunakan evolusi definisi berversi yang menyatakan aturan per item, mode pengisian dan provenance sumber secara eksplisit. Klien lama harus menolak definisi yang kondisinya tidak didukung. Saat aturan tersedia, backend perlu menolak jawaban untuk item tersembunyi, Android perlu menguji perubahan mode dan penyimpanan/replay offline harus mengikat mode, sumber dan versi. Pertahankan makna `filled_by` dan receipt historis. PR ini tidak memasang aturan Q04 atau menambah field spekulatif.

## Checklist kesiapan publikasi

- [ ] Jawab dua pertanyaan Q04 dan arsipkan keputusan dengan sumber persetujuan yang dapat dirujuk. Jika diperlukan, implementasikan dan uji kontrak berversi untuk mandiri, dibantu, dan jawaban observasi keluarga.
- [ ] Cocokkan sumber asli, wording, opsi, instruksi VAS dan persetujuan. Tetapkan versi rilis baru, waktu efektif/kedaluwarsa dan referensi sah. Kandidat review tetap memakai versi yang diblokir.
- [ ] Pada UAT terisolasi, gunakan fixture sintetis untuk menguji isian kosong, sebagian dan semua gejala. Verifikasi bebas memilih/tidak menjawab, clearing, laporan keluarga, histori, dan Q07 Hari 1.
- [ ] Uji pergantian WIB dan versi, restart/reconnect, receipt replay dan karantina. Untuk Q04 bersyarat, uji visibilitas dan penolakan jawaban tersembunyi setelah aturan ditetapkan.
- [ ] Setelah semua keputusan dan uji tersedia, peneliti berwenang meninjau versi aktif, mengonfirmasi publikasi melalui dashboard, lalu memeriksa receipt dan audit.

[Keputusan PR #22](../pr22/decision-register.md) · [TN-RDR-001 menurut PR #20](../pr20/reconciliation.md) · [UAT terisolasi](../../uat/PR-17.md) · [OpenAPI](../../api/openapi.yaml).

## Bukti uji lokal

Laravel/MySQL sintetis lulus 254 tes dan 2.381 assertions dengan empat tes migrasi opt-in dilewati. Android lulus 188 tes termasuk penghapusan jawaban opsional dan sinkronisasi setelah restart. Dashboard lulus 92 tes termasuk preview kandidat tanpa kontrol publikasi. OpenAPI, lint, typecheck, build dashboard dan export Android lulus. Eksperimen ini memakai fixture sintetis. Uji perilaku Q04 bersyarat dan UAT perangkat fisik belum dilakukan.
