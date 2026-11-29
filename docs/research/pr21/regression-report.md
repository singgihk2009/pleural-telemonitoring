# PR-21 — Regresi pada merged main, 29 November 2026 WIB

Checkout `597da9955d31d96f3621fccac7e152f684791ffc`. Node 24.22.3,
pnpm 10.28.2, PHP 8.4 dan MySQL 8.4. Semua penulisan menggunakan instance/
schema disposable dan peserta sintetis. `telenapas_demo` tidak diakses.

| Pemeriksaan lokal | Hasil aktual |
|---|---|
| Frozen install, OpenAPI, lint, typecheck | PASS. |
| Workspace `pnpm test` | PASS. 169 mobile, 91 dashboard. |
| Build dashboard dan Expo Android export | PASS. Android export menghasilkan bundle JS dan aset. |
| Composer validate, Pint, Laravel feature/unit | PASS. 251 tes, 2.315 assertion. Empat tes migrasi opt-in dilewati pada run reguler. Percobaan awal sebelum MySQL siap mendapat connection refused; run setelah readiness lulus. |
| Lifecycle migrasi opt-in | PASS. Empat suite yang dilewati dijalankan terpisah di empat schema baru. |
| Konkurensi nyata | PASS. Dua harness proses/MySQL pada schema terpisah untuk kredensial dan Daily Assessment. |
| Backup/restore sintetis dan upgrade | PASS. Dump schema pra-kalender dipulihkan ke schema baru. ID/tanggal/hari dan daftar trigger cocok. Migrasi kalender diterapkan pada sumber latihan dan salinan restore; entri lama tetap sama dan snapshot tindakan null. |
| Compose dan smoke HTTP lokal | PASS. Konfigurasi repo valid. Smoke dijalankan pada proyek Compose disposable dengan satu instance MySQL baru, dependensi/image existing, dan dashboard static build (override lokal). `/up` 200, `/api/v1/health` berisi `database: connected`, judul dashboard sesuai. Pipeline Compose lengkap pada main diverifikasi terpisah di GitHub. |
| Expo config untuk profil UAT | PASS. Package `id.telenapas.patient.uat` dan scheme `telenapas-uat`; konfigurasi versi source mengunci URL HTTPS yang diminta. Evaluasi awal mencoba menulis telemetry pada home yang tidak tersedia; rerun dengan `EXPO_NO_TELEMETRY=1` lulus. |
| Server target dan APK | NOT VERIFIED. GET HTTPS dari workspace terhenti pada CONNECT 403. Tidak ada akses SSH, deploy, cloud EAS build, atau perangkat fisik. |

## Pemetaan skenario yang teruji

| Area | Bukti otomatis |
|---|---|
| Auth, RBAC, enrollment dan PIN | Suite autentikasi/role, enrollment create/update dan conflict, validasi/blinding, otorisasi PIN dan Laravel audit. Harness konkuren memeriksa reset/reset dan reset/revoke serta token lama. |
| Kalender dan Daily Assessment | `DailyAssessmentTest`, tes enrollment/dashboard dan Router memeriksa perbedaan tanggal pulang/tindakan, WIB midnight, Hari 0/1/30/31, null, lock snapshot, kelayakan dan jawaban opsional absen. |
| Histori, idempotensi dan replay | Suite Laravel dan harness memastikan satu entri immutable, konflik body/harian dan replay identik. Rehearsal restore/upgrade memeriksa retensi hari record pra-migrasi. |
| Antrean Android | `OfflineUI.test.tsx` dan `OfflineQueue.test.ts` mencakup mock SecureStore, receipt tertahan, scope credential/token, reconnect/restart simulasi, karantina dan mismatch tanggal/versi/hari. Ini bukti harness, bukan verifikasi storage native. |
| Edukasi | API mencakup draft/publish/arsip, RBAC dan URL. Android memeriksa external Linking dengan mock. Routing YouTube, browser dan navigasi kembali dari aplikasi eksternal masih perangkat. |
| Health-ITUES | Laravel, dashboard dan Router menguji 20 item, RBAC/audit, preview sintetis dan pengiriman tertutup. |

## CI GitHub

[Bootstrap CI pada SHA merged main](https://github.com/singgihk2009/pleural-telemonitoring/actions/runs/46212578921)
diperiksa pada halaman GitHub Checks. JavaScript, API, dan Compose berstatus
**succeeded**. CI head PR #20 juga lulus pada
[run 46172365894](https://github.com/singgihk2009/pleural-telemonitoring/actions/runs/46172365894).
Bukti ini menyatakan kelulusan kode, tanpa kesimpulan tentang deploy,
publikasi atau perangkat target.
