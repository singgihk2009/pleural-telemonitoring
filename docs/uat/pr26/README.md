# PR-26 · UAT fungsional sintetis TeleNapas

Baseline `1d6fb4e` mencakup PR #25. Peneliti mengonfirmasi protokol final dan izin administratif yang disimpan institusi. [Release candidate Daily Assessment](daily-assessment.release-candidate.json) mempertahankan wording, urutan dan opsi PR #24. Seluruh Q01–Q08 opsional, termasuk Q04 bagi kedua pengisi dan Q07 pada Hari 1. Omission tetap kosong. Kandidat RC disediakan untuk review, dengan versi yang ditolak API publikasi.

## Aktivasi lokal terisolasi

Perintah dijalankan dari root repository. Docker Compose dan Python 3.9+ diperlukan. Instance memakai MySQL 8.4 terpisah tanpa port DB pada host, volume tersendiri, nama schema tetap dan API loopback pada port 18026. Migrasi trigger immutable memakai administrator schema. Proses API tetap memakai akun runtime UAT. Jangan gunakan dump, kunci, kontak atau kredensial dari penelitian.

```bash
umask 077
UAT_PRIVATE="$(mktemp -d)"
export UAT_PRIVATE
python3 - <<'PY'
import base64, os, secrets
from pathlib import Path
p = Path(os.environ["UAT_PRIVATE"]) / "db.env"
p.write_text("UAT_DB_PASSWORD=" + secrets.token_urlsafe(24) + "\n"
             "UAT_DB_ROOT_PASSWORD=" + secrets.token_urlsafe(24) + "\n"
             "UAT_APP_KEY=base64:" + base64.b64encode(secrets.token_bytes(32)).decode() + "\n")
PY
python3 scripts/synthetic-uat.py --credentials "$UAT_PRIVATE/accounts.json" --generate-credentials
uat=(docker compose --env-file "$UAT_PRIVATE/db.env" -f compose.synthetic-uat.yaml)
"${uat[@]}" up -d --build --wait
"${uat[@]}" exec -T mysql sh -ec 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -N -e "SELECT DATABASE()" telenapas_synthetic_uat_test' |
  grep -Fx telenapas_synthetic_uat_test
DB_PASSWORD="$(sed -n 's/^UAT_DB_ROOT_PASSWORD=//p' "$UAT_PRIVATE/db.env")" \
  "${uat[@]}" exec -T -e DB_USERNAME=root -e DB_PASSWORD api php artisan migrate --force
python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["researcher_password"])' "$UAT_PRIVATE/accounts.json" |
  "${uat[@]}" exec -T api php artisan telenapas:provision-synthetic-researcher
```

Akun staf tetap `synthetic-uat-researcher@example.invalid`. File privat memuat kata sandi dan PIN. Bagikan melalui kanal privat saja dan masker saat merekam laporan. Gunakan ulang path `UAT_PRIVATE` untuk instance yang sama. Jangan mengganti rahasia MySQL pada volume yang sudah berjalan.

Siapkan akun Hari 1, 15, 29, dan 30, lalu lakukan publikasi teknis melalui tindakan peneliti eksplisit. Periksa kandidat dan sumber edukasi sebelum mengonfirmasi perintah.

```bash
python3 scripts/synthetic-uat.py --credentials "$UAT_PRIVATE/accounts.json" --cohort REPORT
python3 scripts/synthetic-uat.py --credentials "$UAT_PRIVATE/accounts.json" --cohort REPORT \
  --publish --confirm-publication
python3 scripts/synthetic-uat.py --credentials "$UAT_PRIVATE/accounts.json" --cohort SMOKE --smoke
```

Publikasi memakai login staf, GET versi aktif, CAS, jadwal efektif dan kedaluwarsa, serta konfirmasi eksplisit. Script mengecek profile API sebelum transmisi kredensial. Versi teknis memakai prefix `SYNTHETIC-UAT-`, kode butir `SYNTHETIC_UAT_` dan penanda teknis tetap. Versi berlaku hingga pergantian WIB. Jalankan cohort baru menurut tanggal WIB pada hari berikutnya. Rerun pada hari yang sama meneruskan pekerjaan tanpa rotasi PIN atau perubahan histori. Konflik ditampilkan sebagai kegagalan. Jalankan ulang setelah meninjau status aktual. Smoke API menulis pada cohort SMOKE dan menyisakan akun REPORT untuk perangkat. Script logout setelah selesai.

Dashboard lokal memakai API yang sama.

```bash
VITE_API_BASE_URL=http://127.0.0.1:18026/api/v1 pnpm --filter @pleural/dashboard dev --host 127.0.0.1
```

## APK

### Perangkat melalui USB

Gunakan checkout build yang belum mempunyai folder native. JDK 17, Android SDK platform 37.0, build-tools 37.0.0, NDK 27.1.12297006, CMake 3.22.1, akses dependensi Gradle, dan ADB diperlukan. Build lokal khusus laporan memakai package `id.telenapas.patient.synthetic.local`, penandatanganan internal template Android, dan cleartext terbatas pada loopback. Profil API harus terverifikasi sebelum login. Gunakan `adb reverse` ke host yang menjalankan Compose UAT.

```bash
pnpm install --frozen-lockfile
cd apps/mobile
export APP_VARIANT=synthetic-local
export EXPO_PUBLIC_SYNTHETIC_UAT=local
export EXPO_PUBLIC_API_BASE_URL=http://127.0.0.1:18026/api/v1
CI=true EXPO_NO_TELEMETRY=1 pnpm exec expo prebuild --platform android --no-install
(cd android && ./gradlew --no-daemon assembleRelease)
adb reverse tcp:18026 tcp:18026
adb install -r android/app/build/outputs/apk/release/app-release.apk
```

### Perangkat melalui HTTPS terisolasi

Setelah administrator menyediakan API privat terisolasi di `https://uat-telenapas.sintaraniapp.net/api/v1`, periksa `GET /synthetic-uat/profile` di sana. Dengan akun EAS tim dan signing untuk package `id.telenapas.patient.synthetic.uat`, jalankan dari `apps/mobile` berikut.

```bash
pnpm dlx eas-cli build --platform android --profile synthetic-uat
```

Profil HTTPS memakai identitas berbeda dari APK lama. Build atau publikasi APK tidak menjalankan deployment API. Jangan arahkan profil ini ke domain penelitian.

## Inventaris layar dan langkah perangkat

| Layar/rute | Perilaku aktual dan verifikasi |
| --- | --- |
| Login, pernyataan awal, beranda | Login dan profil memakai API. Pernyataan awal menyimpan pengakuan pada sesi. Hari dihitung dari tanggal pulang dan status akhir ditentukan server. |
| Isi harian dan riwayat | Katalog, status, penyimpanan, receipt dan history memakai API. Uji REPORT Hari 1 dengan jawaban kosong dan Hari 15 dengan jawaban keluarga. Pada uji offline, buka formulir saat online, putus koneksi, antrekan, restart dan sambungkan kembali pada tanggal WIB yang sama. Untuk APK USB, gunakan `adb reverse --remove tcp:18026` untuk memutus API dan `adb reverse tcp:18026 tcp:18026` untuk memulihkannya. Cocokkan receipt dan UUID dengan dashboard. |
| Formulir akhir | Hari 29 belum eligible. Hari 30 dapat review dan mengirim Health-ITUES mentah. Coba kosong dan parsial pada peserta terpisah. Setelah restart, status dapat memulihkan receipt yang sudah committed. |
| Edukasi | List dan detail hanya memuat revisi yang terbit. UAT memublikasikan satu materi teknis dengan referensi EDU-02 yang sudah berada di repo. Uji Tonton Video via aplikasi atau browser, kemudian kembali ke TeleNapas. EDU-04 memakai tautan pendek yang menunggu tujuan kanonik yang ditinjau. |
| Umpan balik, isi ulang, kontak, pesan dan laporan kejadian | Hasil klinis otomatis, jadwal ulang, nomor perawat yang belum dikonfigurasi, pesan dan form laporan kejadian belum tersedia. Tombol sistem untuk bantuan darurat mengikuti perilaku existing. |
| Dashboard | Periksa daftar peserta, receipt publikasi, riwayat per peserta, materi edukasi dan Health-ITUES mentah. Hak akses mengikuti role existing. |

## Prosedur rilis penelitian terpisah

Pertahankan RC hingga pemilik institusi mencocokkan protokol, lampiran instrumen dan bukti persetujuan yang sah. Buat paket versi rilis baru dengan definisi Q01–Q08 tanpa prefix sintetis dan bukti yang dirujuk secara aktual. Peneliti utama menggunakan alur [PR #15](../PR-15.md), mendapatkan versi aktif, mengisi waktu efektif/kedaluwarsa, memeriksa pratinjau dan mengonfirmasi sekali melalui dashboard. Simpan receipt yang cocok dengan versi, referensi, aktor dan waktu. Volume UAT, akun, penanda teknis dan APK lokal tetap di lingkungan uji. Health-ITUES operasional tetap tertutup dan aturan penutupan serta scoring masih memerlukan keputusan.

Tidak ada pengaturan klinis baru. Prosedur ini tidak menambah FCM, WhatsApp, classifier, ambang, atau eskalasi.

## Bukti uji lokal

- Smoke HTTP pada MySQL 8.4 terpisah lulus untuk login dan kelayakan Hari 1/15/29/30, publikasi teknis melalui CAS, dua Daily Assessment dengan masing-masing 0 dan 8 jawaban, satu Health-ITUES Hari 30, replay identik dan pembacaan peneliti. Eksekusi ulang mempertahankan satu publikasi, dua audit Daily dan satu audit Health-ITUES. Tabel klasifikasi, peringatan, notifikasi dan kontak tetap kosong.
- Tautan YouTube EDU-02 cocok dengan referensi API. Integrasi buka eksternal dan antrean restart/reconnect tercakup tes Android. Akses jaringan Cloud menolak permintaan ke tujuan YouTube, situs materi lain, dan redirect EDU-04. Playback, canonical URL EDU-04 dan perilaku pada perangkat fisik masih perlu UAT.
- Laravel/MySQL sintetis 255 tes lulus dengan empat tes migrasi opt-in dilewati dalam suite utama. Jest Android 195 tes, dashboard 93 tes, lint, typecheck, OpenAPI, build dashboard dan export Android lulus.
- Keempat tes migrasi opt-in lulus saat dijalankan terpisah pada schema disposable. Marker UAT mengembalikan HTTP 404 pada API development di luar stack sintetis.
- Expo prebuild dan export varian USB lulus. Gradle native tidak menghasilkan APK dalam Cloud. Maven Central mengalihkan artefak `com.facebook.react:react-android:0.88.1` ke `repo.reactnative.dev` dan proxy menolak akses dengan HTTP 403. Percobaan source build juga tertahan pada unduhan Boost dan dependensi native lain yang masih meminta AAR yang sama. Build memerlukan host build dengan akses ke dependensi resmi. Instalasi perangkat dan CI PR belum terverifikasi.
