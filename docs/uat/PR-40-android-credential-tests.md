# PR #40 — Stabilitas pengujian kredensial Android

Basis e7ca186, merge PR #39. Tes penerbitan PIN sudah ada dengan urutan yang sama pada a8ca62a (PR #35). Perbandingan kedua revisi tidak menemukan perubahan pada AndroidAccess, EnrollmentForm, atau klien API. Perubahan lockfile di antaranya terkait Expo splash, tanpa pembaruan rangkaian React/Vitest/jsdom yang mengubah tes ini.

## Bukti reproduksi

Dengan Node 24.22.3, pnpm 10.28.2, Vitest 4.1.12 dan instalasi frozen lockfile, tes lama lulus 3 dari 3 tanpa beban tambahan. Pada runner yang dipatok ke satu CPU bersama dua proses beban, tes lama gagal 3 dari 3 saat mencari tombol **Terbitkan PIN Android**. Pengulangan diagnostik terpisah mereproduksi kegagalan yang sama.

Saat assertion gagal, editor sudah mengambil data partisipan dan panel Android sudah dirender. Statusnya masih **Belum dapat diverifikasi**, dengan nol request GET kredensial, nol abort, dan tanpa alert error. Tes lama menunggu pencarian role di seluruh halaman saat pemuatan editor dan efek panel berlangsung setelah klik. Pada reproduksi, timeout pencarian tercapai sebelum efek panel menjalankan GET kredensial palsu. Data ini mendukung masalah sinkronisasi harness. Penyebab spesifik kegagalan saat membuka kembali editor di VM operator tidak direproduksi.

## Perbaikan dan cakupan keamanan

Tes sekarang membuka editor dan menerbitkan PIN di dalam async React act agar efek serta promise mock selesai sebelum assertion. Pencarian tombol dan receipt dibatasi ke dialog aktif. Assertion memeriksa satu POST, dua GET sebelum menutup editor, satu GET baru saat membuka kembali, PIN enam digit yang sama dengan fixture request, hilangnya receipt, dua tindakan untuk status aktif, dan ketiadaan PATCH enrolment. Tes menggunakan state server fixture yang berubah saat POST. Tidak ada penambahan sleep atau timeout.

Source runtime, otorisasi, API, validasi revisi, AbortController, dan kondisi lifecycle tidak berubah. Tes dashboard yang sudah ada tetap mencakup denial, pencegahan close/Escape saat write aktif, serta logout dan receipt terlambat. Reset/revoke tetap dijalankan oleh tes komponen dan regresi Laravel.

## Deployment

PR ini hanya mengubah tes dashboard dan bukti QA. Tidak memerlukan migrasi, rebuild APK, modifikasi API, pengiriman email, atau deployment. Build dashboard lokal memakai URL fixture terpisah dari lingkungan tes. Hasil perintah lengkap dicatat di deskripsi PR. Pengujian di VM operator dan perangkat Android nyata belum dijalankan.

## Tindak lanjut pengujian VM operator

Pada head awal PR #40, VM operator melaporkan 11 file lulus dan 1 gagal, dengan 100 tes lulus dan 2 gagal dalam 27,77 detik. Cuplikan mengonfirmasi kegagalan mencari **Terbitkan PIN Android** pada tes close/Escape/write pending di App.test.tsx:440. Cuplikan tidak mengidentifikasi tes kedua.

Di Cloud dengan afinitas satu CPU dan dua proses beban lokal, tes pending tersebut gagal secara terisolasi pada query yang sama. Uji terfokus tiga kasus juga mereproduksi kegagalan tes **credential denial invalidates staff session without revealing PIN** di query tombol awal. Itu adalah kegagalan kedua yang diamati di Cloud. Identitas kasus kedua pada laporan operator masih tidak diketahui. Full dashboard baseline dengan worker default, empat CPU dan dua proses beban di satu CPU lulus 102/102. Suite AndroidAccess baseline pada satu CPU dengan beban yang sama lulus 29/29.

| Tes atau keluarga kasus | Risiko sinkronisasi | Perubahan |
|---|---|---|
| Penerbitan dan buka ulang di App | Efek pemuatan editor harus selesai sebelum efek GET kredensial | Helper membuka editor di async act, memverifikasi GET baru dan menyediakan query dialog |
| Penolakan di App | Tombol dicari sebelum GET kredensial selesai, sehingga POST 403 belum terjadi | Gunakan helper editor, lalu selesaikan mock 403 sebelum memeriksa sesi dan receipt |
| Close, Escape, dan simpan saat pending di App | Pola pembukaan sama dengan tes penolakan. Tes harus mengamati POST yang belum selesai | Klik penerbitan secara sinkron, verifikasi belum ada GET kedua, status abort, close/save/Escape dan ketiadaan PATCH. Selesaikan fixture secara eksplisit setelah assertion guard |
| Logout dan receipt terlambat di App | GET awal perlu barrier. Assertion lama bisa memeriksa UI sebelum promise receipt terlambat diproses | Logout tetap dapat berlangsung saat POST tertahan. Verifikasi abort, selesaikan receipt di async act, periksa ketiadaan GET ulang dan receipt |
| AndroidAccess status, penerbitan, reset, revoke, penolakan dan reload | Mount/rerender dan mock langsung tidak selalu selesai sebelum query UI | Selesaikan mock yang langsung merespons pada batas render atau tindakan. Gunakan query panel, pertahankan assertion body, revisi, fokus dan aksesibilitas |
| AndroidAccess pending, pemeriksaan ulang, dan expiry | Menyelesaikan mock sebelum assertion dapat menyembunyikan kebocoran sementara. Expiry dengan jam nyata bergantung beban | Pertahankan promise tertahan dan periksa state sebelum resolve. Gunakan fake clock hanya pada tes expiry/timer, dengan assertion PIN terlihat sebelum expiry |

Perubahan terbatas pada dua file tes dan catatan ini. Kode runtime, otorisasi, kontrak, database dan APK tetap memakai baseline. Node lokal 24.22.3 dan pnpm 10.28.2 dengan frozen lockfile. Tes tanpa variabel VITE build; build memakai endpoint fixture terpisah. Hasil pengujian final dicatat di bawah. Penerimaan tetap memerlukan pengulangan pada VM operator.

### Hasil pengujian tindak lanjut

| Pemeriksaan | Lulus | Gagal | Dilewati |
|---|---:|---:|---:|
| Setiap tes kredensial dijalankan terisolasi, 4 App dan 29 AndroidAccess | 33/33 | 0 | Tes di luar filter tidak dijalankan |
| App.test.tsx, 10 pengulangan berturut-turut | 18/18 per run | 0 | 0 |
| Dashboard lengkap, 5 pengulangan berturut-turut | 102/102 per run | 0 | 0 |
| Dashboard lengkap, 4 CPU dengan 2 proses beban pada satu CPU, worker default | 102/102 | 0 | 0 |
| Dashboard lengkap, 1 worker | 102/102 | 0 | 0 |
| Empat tes kredensial App, 1 CPU yang dibagi dengan 2 proses beban | 4/4 | 0 | 14 di luar filter |
| App.test.tsx + AndroidAccess.test.tsx | 47/47 | 0 | 0 |
| Laravel pada schema MySQL sekali pakai | 294 | 0 | 4 |
| Mobile Jest | 215 | 0 | 0 |

Lint dashboard lulus dengan satu peringatan existing pada SyntheticResearch.tsx. Typecheck dan build dashboard lulus. Tidak ada pengujian di VM operator, perangkat fisik, atau deployment.
