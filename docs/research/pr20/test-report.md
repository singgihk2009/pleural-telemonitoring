# PR-20 — Laporan uji, 29 November 2026 WIB

Baseline `427fe98`. Laravel, uji upgrade dan harness konkurensi berjalan di
schema disposable pada instance MySQL 8.4 baru. Tidak ada akses ke
`telenapas_demo` atau penggunaan data pasien.

| Pemeriksaan | Hasil |
|---|---|
| Laravel/MySQL, Composer validate dan Pint | PASS. 251 tes, 2.315 assertion, empat tes migrasi opt-in existing dilewati pada suite utama. |
| Kalender dan integritas | PASS. Hari 0/1 dan 30/31 di batas WIB, tanggal pulang berbeda, tanggal tindakan kosong, backdate ditolak, snapshot tersimpan, dan tanggal tindakan dikunci setelah entri. |
| Upgrade schema dengan data lama | PASS. Entri sintetis dibuat pada schema pra-migrasi. Setelah migrasi, snapshot tindakan tetap null dan hitungan hari historis tetap 1. |
| Konkurensi MySQL | PASS. Dua proses penulis, replay identik, konflik body/harian, dan balapan reset/revoke menghasilkan satu entri immutable dan satu audit untuk pengiriman yang diterima. |
| Validasi kandidat dan dashboard | PASS. 91 tes, termasuk isian tanggal terpisah, mapping kandidat dan penolakan oleh parser. |
| Android Jest dan antrean | PASS. 169 tes. Profil membedakan tanggal tindakan dan nilai null, dan antrean mempertahankan body saat tanggal, hari atau versi berubah. |
| Lint, typecheck, OpenAPI, build dashboard dan Android export | PASS. Ekspor Android menghasilkan JavaScript dan aset. |
| Q04 kondisional, Q07 hari 1 dan publikasi instrumen klinis | PENDING. Ringkasan sumber dipetakan, kontrak dan bukti diperlukan. |
| UAT perangkat fisik, APK bertanda tangan dan verifikasi DOCX TN-RDR-001 | NOT VERIFIED. |

Lihat [checklist UAT](uat.md) untuk tahapan setelah review. Tidak ada deployment
atau publikasi operasional.
