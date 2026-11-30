# Checklist UAT rekonsiliasi

Gunakan lingkungan terisolasi dan peserta sintetis sesuai [PR #17](../../uat/PR-17.md). Untuk setiap langkah catat SHA, profil APK, endpoint, peran, fixture, tanggal WIB, hasil observasi serta audit/receipt yang sudah disamarkan. Status alat dan host fisik di bawah merujuk audit ini. Periksa runbook sebelum operator menyiapkan lingkungan. [Runbook PR #21](../pr21/deployment-runbook.md).

- [ ] Verifikasi isolasi database, identitas APK, API/dashboard, akun sintetis dan fixture. Konfirmasi kandidat PR #16/#20 tidak tersedia sebagai instrumen aktif dan endpoint klinis tidak digunakan untuk mutasi.
- [ ] Login tiap peran dan uji larangan silang. Buat/ubah peserta intervensi dan kontrol, issue/reset/revoke kredensial, lalu uji sesi lama dan akses kontak yang dibatasi.
- [ ] Uji tanggal tindakan berbeda dari pulang, hari 0/1/30/31, tanggal kosong dan lintas 00.00 WIB. Setelah entri tersimpan, perubahan tanggal tindakan ditolak dan data historis tetap sama.
- [ ] Pada Android, uji VAS 0/100, pilihan eksplisit, item opsional kosong, review/konfirmasi, TalkBack dan skala font. Cocokkan tanggal, jawaban, versi dan status pada history pasien/dashboard.
- [ ] Mode pesawat sebelum submit, restart, lalu sambung ulang. Pastikan status pending sampai receipt persis; kirim ulang UUID dan periksa satu entri. Uji akun berbeda, konflik tanggal/versi/kalender, receipt salah dan keamanan karantina.
- [ ] Uji alat publikasi hanya dengan paket sintetis, provenance, audit, CAS yang basi, bukti publikasi dan riwayat immutable.
- [ ] Uji EDU-01–04 sesuai fixture. Periksa materi draf tak terlihat, URL artikel/PDF, YouTube dengan/tanpa aplikasinya, koneksi putus dan kembali ke TeleNapas.
- [ ] Verifikasi Health-ITUES tampil sebagai status/review dengan urutan S01–S20; submit dan scoring belum tersedia. Pastikan respons Daily tidak menghasilkan klasifikasi, alert, follow-up, FCM atau WhatsApp.
- [ ] Simpan bukti UAT sintetis dan laporkan hasil negatif/terblokir. Penerimaan penelitian mencakup implementasi CAL-01, keputusan D16 yang masih terbuka, dan keputusan modul terkait.

## Penerimaan implementasi mendatang

Checklist di atas menguji baseline PR #20. Skenario berikut adalah target PR implementasi terpisah dan berstatus NOT VERIFIED.

- [ ] Hari 0 pada tanggal pulang. Uji hari 1/30/31, pergantian WIB dan tanggal tindakan kosong. Periksa status API, submit, dashboard dan pemisahan metadata tindakan.
- [ ] Upgrade dua basis histori, bandingkan snapshot sebelum/sesudah, replay receipt lama dan verifikasi karantina draft lintas cutover. Uji satu entri per tanggal WIB serta klien versi lama.
- [ ] Saat Health-ITUES diimplementasikan, tampilkan 20 item kepada pasien, semuanya opsional dan tanpa pilihan awal. Uji label persis, integer 1–5, skip/null, preservasi wording dan larangan skor hingga sumber serta mapping final tersedia.
- [ ] Simulasikan CLN-01 secara terpisah setelah aturan missing dan staffing tersedia. PR dokumentasi mempertahankan klasifikasi dan notifikasi nonaktif.

## Hasil otomatis dan status lingkungan

| Pemeriksaan | Hasil aktual |
| --- | --- |
| GitHub Actions baseline `c860e3b` | Job `javascript`, `api` dan `compose` sukses. [Run baseline](https://github.com/singgihk2009/pleural-telemonitoring/actions/runs/46342755956). |
| `pnpm validate:openapi` | Lulus. OpenAPI lint tanpa kesalahan. |
| `CI=true pnpm test` | Lulus. Android 169/169 di 9 suite termasuk offline. Dashboard 91/91 di 9 file. |
| Composer validate/lint dan suite Laravel MySQL sintetis | Lulus. 251 tes, 2.315 assertion. Empat tes migrasi opt-in dilewati pada eksekusi utama. |
| Uji migrasi opt-in dan concurrency MySQL | Empat tes migrasi lulus di schema disposable terpisah. Kedua skrip concurrency lulus, mencakup sengketa kredensial, submit bersamaan, UUID replay dan audit tunggal. |
| Lint, typecheck dan dashboard build | Lulus. |
| Export Android | Lulus melalui `EXPO_NO_TELEMETRY=1 EXPO_OFFLINE=1 CI=true corepack pnpm build:mobile`. Percobaan awal gagal karena direktori telemetry Expo tidak tersedia di lingkungan ini. Expo export menghasilkan bundle Android. |
| Compose config dan startup lokal | Lulus. Validasi konfigurasi tenang dan container dashboard/API/MySQL sehat. |
| Perbandingan langsung DOCX RDR-04 dengan JSON | Lulus. SHA-256, 20 pernyataan, empat subskala terurut dan referensi screenshot cocok. |
| Perangkat fisik, host produksi, dan UAT bersama peneliti | NOT VERIFIED. |

### Validasi pembaruan klarifikasi PR #22

OpenAPI, lint, typecheck, 169 tes Android, 91 tes dashboard, build dashboard dan export Android lulus. Composer validate/lint dan 251 tes Laravel lulus pada MySQL sintetis. Empat tes migrasi opt-in dilewati pada eksekusi pembaruan ini. Bukti eksekusi terpisah pada tabel sebelumnya berasal dari audit awal. Compose config, smoke test `/up`, API health dan dashboard lokal lulus. Respons CORS mengiklankan origin dashboard tetap, termasuk untuk permintaan dari origin lain yang tidak memperoleh izin baca browser.
