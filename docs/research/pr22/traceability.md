# Jejak kebutuhan dan item Daily Assessment

ID P, V, S, R, H dan G merujuk [register sumber](source-register.md). Halaman R di bawah dilaporkan dalam PR #20. Klarifikasi terbaru merujuk P hlm. 16–17. Isi halaman dan metadata persetujuan masih harus diverifikasi dari PDF asli.

| Kebutuhan | Lokasi sumber | Mapping dan pemilik penerimaan |
| --- | --- | --- |
| CAL-01, CAL-02 | S hlm. 2, V hlm. 12, P klaim kalender, R hlm. 5/Lampiran C | CAL-01 mengonfirmasi tanggal pulang. IT mengoreksi kalender tindakan PR #20 dan membuktikan kompatibilitas legacy. [Kalender](calendar.md). |
| DA-01 hingga DA-08, D16-02 hingga 05 | V hlm. 6, S hlm. 3, R hlm. 3–4/Lampiran A–B | Mapping di bawah. Peneliti utama mengesahkan setiap baris dan IT menguji schema sebelum publikasi. |
| DA-VAS | S hlm. 3–4, V hlm. 5, R definisi resmi belum terverifikasi | Kontrol native meminta pilihan eksplisit 0–100. Verifikasi anchor dan wording serta usability perangkat. Pemilik peneliti dan IT. [VasControl](../../../apps/mobile/src/patient/VasControl.tsx). |
| DA-OFF | S hlm. 7, V hlm. 8, R hlm. 5/Lampiran C | Same-day, UUID, karantina dan receipt. Tim IT menguji replay dan lintas hari tanpa perubahan draft. [UAT](uat.md). |
| CLN-01 | P hlm. 16–17 menurut CLN-01, V hlm. 9–10, S hlm. 4, 7 | Algoritme dikonfirmasi berlaku. Tim memverifikasi transkripsi dan menyelesaikan aturan missing serta SOP staffing sebelum integrasi. [Aturan](clinical-rules.md). |
| OUT-01, HITU-02 | V hlm. 12, S hlm. 4–6, H §1–2, P belum dilacak dan R hlm. 7 dilaporkan | Outcome kedua kelompok dan Health-ITUES dilacak terpisah. HITU-02 menetapkan 20 item opsional untuk pasien, raw 1–5 atau null tanpa default. Jendela, koreksi dan scoring tetap terbuka. [Gap outcome](outcomes-health-itues.md). |
| EDU-01–04 | V hlm. 7, S hlm. 2 dan 7, PR #19 | Katalog versi dan tautan eksternal. Peneliti, pemilik materi dan IT memeriksa hak, URL, akses offline dan perangkat. [Inventaris](implementation-gaps.md). |
| DATA-01 | V hlm. 12, S hlm. 2 dan 7, G PR #21 | RBAC, jejak akses dan draft kamus ekspor. Pengelola data dan peneliti menyetujui minimisasi dan tes akses. [Kamus draf](../pr21/research-data-dictionary-draft.md). |

## Wording, urutan dan kontrak

V hlm. 6 menampilkan label ringkas wireframe berikut. S hlm. 3 memuat urutan topik yang sama. Kolom kandidat menyalin wording persis dari [JSON PR #20](../pr20/daily-assessment.candidate.DO-NOT-PUBLISH.json) untuk review. Kandidat mengutip R, dengan atribusi yang masih harus dicocokkan ke DOCX. Q01–Q08 adalah urutan dan kode kandidat PR #20. Kandidat PR #16 memakai Q1–Q8 dan kode opsi TIDAK/YA. Nomor versi PR #20 masih `null` dan tidak diterbitkan. Setiap item masih `required: null`. Opsi biner kandidat diurutkan Tidak (`NO`), Ya (`YES`). Topik berikut hanya bisa muncul melalui definisi versi aktif, sehingga fixture sintetis tidak membuktikan ketersediaan pertanyaan klinis.

| Posisi/kode | V hlm. 6, label dan opsi | Kandidat PR #20, wording persis | Risiko, tindakan dan penerimaan |
| --- | --- | --- | --- |
| 1 / Q01 | Sesak saat istirahat, Tidak/Ya | Apakah Anda sesak saat istirahat? | Berlaku umum pada rancangan. Peneliti konfirmasi wording, kriteria wajib dan periode. IT membuktikan pilihan dan missing tersimpan sesuai versi. |
| 2 / Q02 | Nyeri dada, Ringan/Hebat di wireframe. Catatan mengusulkan Tidak/Ringan-sedang/Hebat. | Apakah Anda mengalami nyeri dada? | Kandidat Tidak (`NONE`), Ringan-sedang (`MILD_MODERATE`), Hebat (`SEVERE`). Peneliti konfirmasi skala, makna nihil dan wajib. IT uji opsi terurut serta tolak kode di luar versi. |
| 3 / Q03 | Bibir/ujung jari kebiruan, Tidak/Ya | Apakah bibir atau ujung jari kebiruan? | Konfirmasi apakah observasi mandiri dapat dinilai dan kapan boleh kosong. Peneliti menetapkan, IT membuktikan nilai hilang tidak menjadi `NO`. |
| 4 / Q04 | Penurunan kesadaran, bingung (keluarga), Tidak/Ya | Apakah terjadi penurunan kesadaran atau kebingungan? | V menyatakan keluarga mengisi. R Lampiran B dilaporkan menyembunyikan untuk isi mandiri, bantuan keluarga tetap membutuhkan jawaban pasien. API hanya punya `filled_by` pada form. Peneliti tetapkan operator, sumber dan ketidakmampuan menjawab. IT uji semua cabang sebagai kontrak baru, termasuk hidden/NA/missing serta provenance. |
| 5 / Q05 | Batuk darah, Tidak/Ya | Apakah Anda batuk darah? | Berlaku umum pada rancangan. Peneliti tetapkan wording, periode dan wajib. IT membuktikan jawabannya tidak otomatis memicu hasil klinis. |
| 6 / Q06 | Demam, Tidak/Ya | Apakah Anda mengalami demam? | R dilaporkan `> 37,5 °C`. UI/API bersifat pilihan, tanpa input/validasi suhu khusus. Peneliti tetapkan operator, satuan dan opsi ketika suhu tidak diketahui. IT uji batas hanya setelah kontrak sah. |
| 7 / Q07 | Batuk bertambah, Tidak/Ya | Apakah batuk Anda bertambah? | Kandidat mencatat pembanding hari sebelumnya dari ringkasan R. Belum ada kontrak hari 1 atau hari pembanding kosong. Peneliti tetapkan applicability/required. IT buktikan tidak ada pembanding yang diimputasi. |
| 8 / Q08 | Bekas tusukan nyeri/rembes/bengkak, Tidak/Ya | Apakah bekas tusukan terasa nyeri, rembes, atau bengkak? | Satu jawaban mencakup tiga observasi tanpa rincian. Peneliti tetapkan apakah salah satu cukup dan aturan observasi sebagian. IT uji satu kode dan beda jawaban kosong versus negatif. |

API existing menerima pertanyaan berurutan, kode opsi dan required per definisi versi aktif. Pengisian dinamis dan kebijakan opsional sintetis telah diuji. Berlaku kondisional dan sumber jawaban per-item memerlukan kontrak baru. Publikasi klinis memerlukan sumber aktual, approval reference, versi, masa berlaku, kesiapan kontrak dan konfirmasi eksplisit peneliti utama. [OpenAPI](../../api/openapi.yaml) · [Migrasi publikasi](../../../apps/api/database/migrations/2026_11_08_000007_add_instrument_publications.php).
