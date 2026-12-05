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
