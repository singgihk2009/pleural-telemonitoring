# PR-21 — Status TeleNapas per 29 November 2026 WIB

## Baseline dan bukti

- GitHub menandai [PR #20](https://github.com/singgihk2009/pleural-telemonitoring/pull/20)
  sebagai **Merged**. Fetch `origin/main` mengembalikan
  `597da9955d31d96f3621fccac7e152f684791ffc`. Isi tree identik dengan head
  PR #20 `966ad956fcecf3f37a6dac6dfe9f5c24cadbfcba`, termasuk perbaikan tes
  OfflineUI. Merge menggunakan commit berbeda dari head PR.
- [CI head PR #20](https://github.com/singgihk2009/pleural-telemonitoring/actions/runs/46172365894)
  dan [Bootstrap CI pada main](https://github.com/singgihk2009/pleural-telemonitoring/actions/runs/46212578921)
  berstatus lulus untuk JavaScript, API dan Compose. Bukti regresi ulang
  ada di [laporan](regression-report.md).
- Repository menyediakan Compose loopback untuk development, workflow CI,
  kontrak OpenAPI dan profil EAS UAT. Tidak ada vhost, unit service, atau
  konfigurasi host `/var/www/telenapas` pada tree ini. SHA yang berjalan di
  domain target belum diverifikasi. Permintaan GET `/api/v1/health` dari cloud
  berhenti pada CONNECT HTTP 403 dan tidak membuktikan status server tujuan.

## Cakupan tersedia dan batasnya

| Area | Status di main | Sisa untuk UAT atau rilis |
|---|---|---|
| Login dan RBAC | Staf/pasien terpisah, scope dan audit, pembutaan/grant existing | Verifikasi login, token revoke dan scope di instance UAT target. |
| Enrollment dan PIN | Registrasi/edit, baseline, tanggal tindakan independen, terbit/reset/cabut PIN | Catat sumber tanggal tindakan sintetis; token lama harus tidak bisa menulis setelah reset/cabut. |
| Daily Assessment | Kalender prosedur WIB, Hari 1–30, validasi versi aktif, VAS dan jawaban katalog, satu HARIAN/tanggal, histori | Kandidat Q01–Q08 tetap DO-NOT-PUBLISH. Q04, Q07 hari pertama dan status wajib belum selesai. |
| Offline | SecureStore, UUID dan receipt exact, karantina, retry dan scope akun | APK asli, mode pesawat, restart proses, reconnect serta tengah malam WIB pada perangkat. |
| Edukasi | CRUD draf, publish/arsip manual, histori, Android membaca publikasi dan membuka URL eksternal | Review deskripsi/ref artikel, cakupan video EDU-02, tujuan kanonik EDU-04 serta uji routing/fallback perangkat. |
| Health-ITUES | Katalog 20 pernyataan read-only dan audit akses review; Android hanya preview sintetis di UAT yang diizinkan | Target, skala/label, missing, skoring, jadwal dan ekspor respons belum diputuskan. |
| Monitoring, follow-up dan outcome | Skema dan sebagian pembacaan scope tersedia; menu feedback, VAS ulang, pesan/kejadian belum operasional penuh | SOP, aturan klasifikasi dan eskalasi, kontrak penulisan, outcome dan definisi readmission terpisah. |
| Ekspor riset | Pembacaan API terbatas menurut RBAC; belum ada export dataset yang disahkan | Review [dictionary draft](research-data-dictionary-draft.md), pseudonim, scope dan akses. |

## Migrasi dan kontrak yang perlu dicocokkan

Skema baseline 2026-11-03 diikuti migrasi revisi PIN dan provenance pada
2026-11-07, receipt publikasi immutable pada 2026-11-08, Health-ITUES dan
Edukasi pada 2026-11-25, lalu kalender prosedur
`2026_11_28_000010_add_daily_procedure_calendar`. Migrasi terakhir menambah
tanggal tindakan nullable pada peserta dan snapshot entri plus FK. `hari_ke`
terbentuk dari tanggal tindakan untuk entri baru dan tanggal pulang historis
untuk entri dengan snapshot null. Kiriman baru tanpa tanggal tindakan ditolak.
API tetap menjaga varian status `study_day: null`, keterikatan versi/UUID,
status scope dan idempotensi. APK/dashboard/API perlu dipasangkan.

Lihat [OpenAPI](../../api/openapi.yaml), [rekonsiliasi PR #20](../pr20/reconciliation.md),
[runbook server](deployment-runbook.md), dan [checklist UAT](uat-checklist.md).
