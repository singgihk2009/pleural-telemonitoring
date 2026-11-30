# Koreksi kalender Daily Assessment ke tanggal pulang

CAL-01 mengonfirmasi bahwa Hari 0 adalah tanggal pulang, dengan rujukan peneliti ke protokol final hlm. 16–17. Verifikasi dokumen persetujuan formal tetap dicatat terpisah. [Keputusan peneliti](../pr22/decision-register.md).

## Gap dan perubahan

| Area | Gap pada PR #20 | Perilaku koreksi |
| --- | --- | --- |
| Status dan submit | Tanggal tindakan menentukan hari, termasuk kelayakan saat tanggal tindakan kosong. | Tanggal pulang menentukan hari kalender Asia/Jakarta. Hari 0 dan 31 tidak memenuhi syarat. Hari 1–30 mengikuti jadwal instrumen yang berlaku. Status dan POST memakai perhitungan yang sama. |
| Enrollment | Perubahan enrollment dan submit dapat berlomba. Tanggal tindakan menjadi anchor historis. | Pertahankan lock peserta dan optimistic concurrency pada enrollment. POST mencocokkan hari studi di bawah lock peserta. Tanggal pulang dan VAS baseline pra-pulang tetap terkunci setelah histori tercatat. Tanggal tindakan tetap terpisah dan tetap terkunci bila direferensikan entri historis. |
| MySQL dan provenance | PR #20 menghitung `hari_ke` dari `COALESCE(tanggal_tindakan, tanggal_pulang)`. | Tidak diperlukan migrasi. Pada entri, snapshot tindakan non-null secara eksplisit menandai `procedure_v1`. Entri berbasis pulang memakai snapshot tindakan null dan dilaporkan sebagai `discharge_v1`. Untuk entri baru, metadata tindakan tetap berada pada enrollment. Kolom generated, unique key satu HARIAN per peserta per tanggal WIB dan FK historis tetap berlaku. |
| API dan instrumen | Payload lama tidak membawa basis atau hari studi sehingga draft yang sama dapat ditafsirkan ulang oleh server. | Submit baru harus membawa `calendar_policy=discharge_v1` dan `study_day` dari status, selain UUID, tanggal WIB dan versi instrumen. Keduanya ikut fingerprint. Replay lama dengan payload identik mempertahankan fingerprint dan format receipt lama. Riwayat menampilkan basis yang digunakan masing-masing entri. Kontrak publikasi dan versi instrumen tetap berlaku. |
| Android dan dashboard | Beranda Android dan label enrollment mengikuti tanggal tindakan. Receipt offline belum mencocokkan hari persis. | Beranda memakai tanggal pulang. Riwayat menandai basis tindakan historis. Queue mempertahankan draf pada konflik basis, hari, tanggal atau versi. Receipt dicocokkan dengan hari, basis dan payload. Pencarian UUID dapat memulihkan receipt lama yang sesuai tanpa mengirim ulang. |

## UAT sintetis

Gunakan lingkungan terisolasi dan [fixture PR #17](../../uat/PR-17.md). Siapkan snapshot sintetis legacy berbasis pulang dan tindakan melalui baseline yang sesuai sebelum menguji upgrade.

1. Buat peserta sintetis dengan tanggal tindakan sama dengan, dua hari sebelum, dan kosong relatif terhadap tanggal pulang. Verifikasi Hari 0/1/30/31 di status API dan beranda Android. Uji satu detik sebelum dan tepat pada tengah malam WIB. Enrollment tanpa tanggal pulang harus ditolak.
2. Pada Hari 1, simpan satu entri HARIAN. Ulangi UUID dan body yang persis sama untuk mendapatkan receipt asli, lalu coba UUID baru pada tanggal yang sama untuk memastikan konflik. Bandingkan API, riwayat Android dan dashboard. Uji perubahan tanggal pulang yang bersamaan dengan submit sebelum riwayat pertama tercatat.
3. Bandingkan snapshot sebelum dan sesudah upgrade untuk kedua basis historis, termasuk hari studi, UUID, timestamp, versi dan audit. Pada hari pulang yang sudah memiliki entri lama, status dapat menampilkan Hari 0 dan receipt historisnya secara bersamaan. Receipt tersebut tetap menunjukkan hari asli.
4. Siapkan antrean lama dengan hari numerik yang sama di kedua basis. Restart dalam keadaan offline dan sambungkan kembali setelah upgrade. Tanpa receipt yang cocok, isian harus tetap terenkripsi dan masuk rekonsiliasi tanpa POST baru. Ulangi dengan receipt lama yang sudah valid di server, versi instrumen berubah, serta kesalahan hari atau basis pada receipt. Draf lama yang belum dikonfirmasi tetap berisi isian dan konteks asli sampai ditinjau atau dibuang dengan konfirmasi.
5. Uji APK lama terhadap API baru. Submit tanpa konteks baru mengembalikan konflik, sementara replay identik dan riwayat tetap tersedia. Verifikasi versi APK baru sebelum membuka pengisian. Catat hasil perangkat dan SHA secara terpisah.

## Deployment dan rollback

Sebelum membuka tulis, koordinasikan persetujuan cutover, peserta aktif, hari yang terlewat atau tumpang tindih, serta peninjauan antrean dengan peneliti dan pengelola data. Inventarisasi entri menurut snapshot basis secara baca-saja dan batasi akses. Jangan menganggap record sintetis atau historis dapat dinomori ulang. Susun backup dan latihan restore terisolasi sesuai [runbook PR #21](../pr21/deployment-runbook.md).

Terapkan API dan klien dengan jendela tulis terkendali. Lakukan smoke test status, submit sintetis, replay dan histori sebelum pembukaan. Jika perlu rollback, hentikan penulisan Daily Assessment terlebih dahulu. API lama akan menerima penulisan berbasis tindakan kembali dan tidak mengenali fingerprint kontekstual baru. Pertahankan salinan data, antrean perangkat dan receipt yang sudah diterbitkan. Setelah ada entri baru, utamakan perbaikan maju atau pertahankan layanan baca-saja sampai jalur replay kompatibel tersedia. Hindari penurunan versi APK yang membuka antrean baru dengan parser lama.

## Bukti verifikasi lokal

- Laravel/MySQL sintetis lulus 252 tes, 2.339 assertions. Empat tes migrasi opt-in dilewati pada suite utama. Tes opt-in preservasi entri Daily Assessment lulus terpisah pada schema kosong.
- Skrip concurrency MySQL lulus untuk submit bersamaan, replay, konflik UUID/tanggal, revokasi dan perubahan tanggal pulang saat submit menunggu lock.
- Android 172 tes dan dashboard 91 tes lulus. OpenAPI, lint, typecheck, build dashboard, export Android dan smoke test Compose lulus.
- UAT perangkat fisik dan deployment belum diverifikasi.
