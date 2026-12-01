# PR-31 — Kesiapan pilot TeleNapas

Durasi pilot yang direncanakan adalah 30 hari, dengan Harian pada Hari 1–30 WIB setelah tanggal pulang. Basis main `3919d94` mencakup PR #01–30. Pilot menggunakan API dan dashboard yang sama dengan runtime terpisah, `APP_ENV=research` dan MySQL `telenapas_research`. API memerlukan flag persetujuan eksplisit, key aplikasi, debug mati dan seluruh flag simulasi mati. Profil Android `research-pilot` memeriksa mode sebelum mengirim PIN atau memulihkan token. Request APK menyertakan penanda mode yang ditolak oleh runtime yang berbeda. SecureStore sesi dan kunci antrean dipisahkan dari UAT walaupun package tetap sama. APK dengan package sama harus memiliki signer yang sama untuk upgrade dan hanya satu build dapat terpasang pada satu perangkat.

## Matriks fitur

| Fitur | Status pilot | Bukti atau blocker |
| --- | --- | --- |
| Auth staf, RBAC, PIN, rate limit, rekonsiliasi token | Tersedia setelah gate | Gunakan peran dan penugasan existing. Kontrol tanpa PIN pasien. Uji dengan akun peneliti dan perawat yang ditugaskan serta perawat lain sebelum enrolment. |
| Enrolment intervensi/kontrol dan penguncian histori | Tersedia setelah gate | UAT mensyaratkan penanda sintetis. Kontak kosong atau seluruhnya null diterima. Nilai kontak yang terisi ditolak saat membuat atau mengubah peserta. Pilot menolak kode/consent sintetis. Gunakan kode pseudonim; pisahkan pemetaan identitas sesuai tata kelola institusi. |
| Penugasan perawat | Kebijakan akses tersedia | UI penugasan lengkap belum tersedia. Pengelola data perlu prosedur penugasan terotorisasi yang diuji, tanpa memberi hak peneliti ke perawat. |
| Kalender, VAS baseline/pengisian, riwayat, antrean offline | Implementasi tersedia, publikasi diperlukan | Day 0 saat pulang, Day 1–30 WIB. Gunakan instrumen penelitian yang disahkan dan publikasi eksplisit oleh peneliti. Uji app fisik untuk receipt persis, restart, reconnect, UUID, pergantian hari dan karantina. |
| Edukasi | Tersedia setelah review | Publikasikan hanya materi dan tautan yang dibenarkan. Uji daftar, detail dan browser. |
| Health-ITUES mentah | Tertutup untuk pilot | Koleksi Day 30+ yang ada hanya simulasi. Penutupan, koreksi dan alur pengumpulan operasional perlu keputusan. Wording, subskala, opsi dan missingness tetap seperti PR #25. Skor final belum disetujui. |
| Monitoring Hijau/Kuning/Merah, VAS ulang, acknowledgement, eskalasi, dashboard monitoring | Hanya sintetis | CLN-01 mengonfirmasi algoritme protokol, tetapi aturan operasional, pemetaan sumber dan tata kelola belum dibuktikan. Jangan menyajikan simulasi sebagai temuan klinis. |
| Pengingat lokal, inbox dan kontak perawat | Hanya sintetis | Izin, intent dan penjadwalan telah diuji pada suite UAT. Pengantaran Android fisik dan jadwal/pesan operasional belum diverifikasi. FCM bukan prasyarat kecuali ditetapkan peneliti. |
| Laporan kejadian, luaran dan readmission | Alur tulis hanya sintetis | Perlu kriteria, sumber verifikasi, kewenangan, periode dan penanganan koreksi. Laporan insiden tidak menjadi luaran otomatis. |
| CSV baseline dan Harian | Gate ekspor terpisah | Hanya peneliti berizin. Dataset mentah berpseudonim, tanpa kontak, skor, temuan simulasi atau data identitas petugas. Unduhan diaudit. Skema mengikuti kolom peserta dan Harian pada [kamus data PR-29](../PR-29.md#kamus-data-csv). |

## Keputusan yang masih perlu dikonfirmasi

- **D16-01 / SRC-01.** Peneliti mengonfirmasi protokol final dan institusi menyimpan izin. Verifikasi salinan terkendali beserta lampiran instrumen, revisi dan rujukan persetujuan aktual sebelum tindakan publikasi. [Register keputusan](../../research/pr22/decision-register.md)
- **D16-02 / DA-01 dan DA-02.** Delapan item tampil dan opsional, Q04 untuk pasien maupun keluarga, Q07 tetap terlihat Hari 1. Cocokkan wording, urutan dan mapping teknis setiap opsi dengan lampiran terkendali. Jawaban hilang tetap hilang. [Kandidat harian](../../research/daily-instrument/README.md)
- **D16-03 / DA-03.** Tiga pilihan Q02 yang dikonfirmasi tetap Tidak, Ringan-sedang, Hebat. Konfirmasi versi yang akan dipublikasikan dan provenance. Q08 tetap satu pertanyaan. [Kandidat harian](../../research/daily-instrument/README.md)
- **CLN-01.** Konfirmasi kebutuhan klinis minimum untuk pilot, gejala hilang, tingkat respons, jadwal jaga, perawat cadangan, cara pemantauan manual dan penanganan kegagalan. Jika pemantauan manual belum diotorisasi sebagai alternatif untuk fitur yang belum tersedia, jangan mulai enrolment. [Aturan klinis](../../research/pr22/clinical-rules.md)
- **HITU-02 dan luaran.** Sahkan penutupan dan koreksi Health-ITUES, metodologi analisis, definisi A/B/C dan readmission, sumber verifikasi, serta persetujuan variabel ekspor dan masa retensi. [Outcome dan Health-ITUES](../../research/pr22/outcomes-health-itues.md)

Keputusan rilis saat ini **NO-GO untuk enrolment aktual**. Verifikasi dokumen, persetujuan atas cakupan pilot minimum, kesiapan VM, uji APK fisik dan checklist institusi masih diperlukan.

## Validasi aktual

- Laravel MySQL: 270 lulus, 4 tes opt-in dilewati. Android Jest: 203 lulus. Dashboard Vitest: 95 lulus.
- OpenAPI, lint, typecheck, build dashboard standar/pilot serta ekspor JavaScript Android dengan profil pilot lulus.
- Smoke HTTP pada MySQL disposable khusus pilot lulus untuk profil, penolakan penanda sintetis, enrolment fixture fiktif, penerbitan PIN, Hari 1, hak peneliti/perawat/pasien, ekspor baseline dan header Harian, serta penolakan endpoint simulasi. Publikasi klinis tidak dijalankan.
- VM penelitian, APK native bertanda tangan, Android fisik dan pengantaran pengingat belum diuji. Tidak ada enrollment peserta aktual atau deployment.

### Verifikasi ulang setelah review PR #31

- Laravel pada MySQL disposable 271 lulus dan 4 tes opt-in dilewati. Regresi enrolment mencakup create dan update dengan kontak null, objek kosong, objek seluruhnya null, serta setiap field berisi nilai. Jalur kontak terenkripsi di luar UAT tetap lulus.
- Android Jest 203 dan dashboard Vitest 95 lulus. Tes navigasi terfokus memverifikasi penolakan kedua arah sebelum PIN dikirim. API UAT lokal mengembalikan profil sintetis dan 503 untuk mode pilot. Bukti respons API pilot dari rehearsal sebelumnya tercatat di atas.
- OpenAPI, lint, typecheck, build dashboard standar/pilot dan ekspor JavaScript APK lulus. Expo config memverifikasi nama TeleNapas Penelitian, package `id.telenapas.patient.uat`, proyek EAS existing dan profile `research-pilot` dengan HTTPS yang ditetapkan.
- Pemeriksaan lokal terhadap file pilihan algoritme arsip Git EAS dan snapshot Git tidak menemukan file env privat, akun, keystore atau pola kredensial yang diuji. EAS `build:inspect` yang terautentikasi membutuhkan akun Expo. Belum ada build, verifikasi signer atau pengujian fisik.
- Verifikasi pilot live memerlukan bukti `@@server_uuid` berbeda serta pemeriksaan privat atas DB grants, APP_KEY, storage, backup dan restore menurut runbook. Status VM UAT yang dilaporkan operator tidak membuktikan isolasi instance pilot.
