# PR #20 — Perbaikan CI JavaScript

GitHub Actions Bootstrap CI run `46170763681`, job `141058451567`,
gagal pada `pnpm test` dengan timeout Jest 5.000 ms pada tes pertama
`OfflineUI.test.tsx`. JavaScript build langkah berikutnya dilewati.
API dan Compose lulus pada run tersebut.

## Penyebab dan perubahan

Reproduksi menggunakan Node v24.22.3 sesuai major `.nvmrc`, pnpm 10.28.2
sesuai pin, `CI=true`, dan instalasi frozen lockfile. Patch Node runner
GitHub tidak dapat diverifikasi. Sebelum perubahan, tiga run terisolasi
dan suite mobile biasa lulus. Dengan `--no-cache` dan CPU terbatas,
tes yang sama kembali melampaui 5.000 ms. Stack menunjukkan lazy load
React Native `StyleSheet` saat pencarian formulir pertama, sebelum POST.
Instrumentasi sementara mencatat render awal sekitar 6,2 detik pada
satu CPU dengan beban tambahan. Mock penyimpanan dan request pada
baseline tidak menahan promise secara sengaja. Fixture status memakai
hari yang sama sepanjang tes. Perbandingan dengan main menunjukkan tes
ini identik dan perubahan kalender hanya menambah pemeriksaan perubahan
hari pada revalidasi antrean.

`apps/mobile/OfflineUI.test.tsx` sekarang menahan respons POST secara
eksplisit. Tes memeriksa satu POST, state lokal `SYNCING`, dan absennya
UI sukses saat receipt tertahan, lalu melepas receipt dalam `act` dan
memeriksa `SYNCED` beserta receipt yang tersimpan. Budget 20 detik
hanya untuk tes pertama yang memuat renderer dingin. Pada reproduksi
cold dengan beban yang sama, tes lulus dalam 14,2 detik. Batas query,
`waitFor`, dan timeout global tetap berlaku.

## Verifikasi lokal

- Tes target lulus lima kali berturut-turut dalam 0,25–0,45 detik
  per tes pada cache hangat, dan lulus pada reproduksi cold.
- Suite `OfflineUI.test.tsx` lulus 26 tes. Mobile lulus 169 tes
  dan dashboard 91 tes pada run workspace.
- Validasi OpenAPI, lint, typecheck, build dashboard, dan ekspor Android lulus.

Risiko regresi terbatas pada harness pengujian. Runtime, kontrak API,
kalender, data penelitian dan kebijakan karantina tidak berubah.
Status GitHub Actions untuk revisi perbaikan diperiksa terpisah.
