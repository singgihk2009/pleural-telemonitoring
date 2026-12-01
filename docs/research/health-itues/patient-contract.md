# Health-ITUES penilaian akhir pasien

Baseline setelah merge PR #24 adalah `5bf122b`. Katalog isi `health-itues-v1.0.json` mempertahankan wording literal, empat subskala dan urutan S01–S20 sesuai HITU-01. [Spesifikasi isi](specification.md). Kontrak `health_itues_response_v1` memasangkan katalog itu dengan skala mentah dan metadata interpretasi versi 1.0. Band interpretasi mengutip klarifikasi peneliti. Aplikasi menyimpan jawaban mentah dan versi tanpa skor atau label hasil per responden.

## Kontrak dan akses

- Pasien INTERVENSI aktif dengan kredensial yang berlaku memperoleh status dan receipt miliknya. Server memakai tanggal pulang sebagai Hari 0 dalam kalender Asia/Jakarta. Sebelum Hari 30, status belum eligible.
- Pengumpulan tetap mati secara default. `TELENAPAS_HEALTH_ITUES_COLLECTION=true` memerlukan keputusan aktivasi terpisah. Bila diaktifkan, pembukaan Hari 30 didukung. Untuk Hari 31 ke atas, server memberi `closure_pending` pada lingkungan operasional sampai cakupan periode disetujui. Simulasi tanpa tanggal tutup tersedia pada UAT sintetis terisolasi dengan flag dan schema PR #17. Keputusan ini menahan pengumpulan pasca-Hari 30 sambil menunggu penutupan resmi.
- POST membawa `submission_id`, `version`, `contract_version` dan objek `answers`. Nilai yang diterima adalah integer 1–5 atau null per kode. Null dihapus dari objek simpan, sehingga pengiriman kosong disimpan sebagai `{}` dan tetap merupakan respons final. Hari, grup, dan identitas tidak berasal dari payload.
- Satu respons immutable per pasien dan versi. UUID/payload dengan jawaban kanonik identik mengembalikan receipt asli, termasuk setelah perubahan kelayakan. UUID sama dengan isi berbeda, UUID pasien lain, atau UUID baru pada versi yang sudah diisi memicu konflik.
- Penyimpanan memakai fondasi `health_itues_versions` dan `health_itues_responses` dengan relasi peserta aditif. Baris lama tanpa tautan tetap utuh dan tidak dimasukkan ke proyeksi pasien atau ekspor. Snapshot versi disimpan dalam transaksi respons pertama untuk provenance. Transaksi juga menulis audit dengan kode tetap, tanpa jawaban atau identitas pasien.
- Dashboard peneliti utama memuat proyeksi mentah paginasi dengan kode peserta, versi dan jawaban saja. Data kontak, UUID internal, timestamp, skor dan band per responden dikecualikan. Endpoint diaudit dan merupakan fondasi ekspor. Pengunduhan massal menunggu keputusan tata kelola.
- Android meminta review dan konfirmasi eksplisit. Saat koneksi terputus, layar yang masih aktif dapat mengulangi UUID/payload identik. Setelah restart, status server memulihkan receipt yang sudah tersimpan. Jawaban yang belum sampai ke server berada di memori sesi dan perlu diisi ulang bila aplikasi ditutup. Modul ini tidak menggunakan antrean Daily Assessment.

[OpenAPI](../../api/openapi.yaml) · [Kesiapan dan keputusan](readiness.md).

## UAT sintetis

1. Isolasi schema dan peserta sesuai [PR #17](../../uat/PR-17.md). Aktifkan flag koleksi hanya pada lingkungan uji. Catat versi dan pengaturan yang digunakan.
2. Verifikasi Hari 29 tepat sebelum pukul 00.00 WIB, Hari 30 pada batas itu, selisih tanggal tindakan/pulang, serta Hari 31 pada status closure operasional dan simulasi UAT.
3. Cocokkan seluruh 20 pernyataan, subskala, urutan dan label 1–5. Pastikan opsi awal kosong. Uji semua kosong, sebagian dan seluruhnya terisi. Hapus satu pilihan dan periksa omission di receipt serta dashboard.
4. Kirim nilai pecahan, string, di luar rentang, kode asing dan versi usang. Verifikasi kegagalan tanpa penyimpanan parsial.
5. Simulasikan putus koneksi sebelum dan sesudah commit. Ulangi UUID/payload yang sama dan periksa receipt; restart lalu muat ulang status tanpa POST baru. Uji duplikasi, UUID lintas pasien, pasien kontrol, staf nonpeneliti dan peneliti dengan role yang membatasi akses.
6. Cocokkan respons dan audit histori. Pastikan proyeksi dashboard memakai kode peserta, tidak menampilkan skor atau interpretasi individual, dan tidak membagikan identitas langsung.

Penutupan operasional, koreksi respons, rumus total/subskala, reverse scoring, minimum jawaban, pembulatan, perlakuan missing dalam skor serta tata kelola ekspor masih memerlukan keputusan. Pengujian perangkat fisik harus dicatat terpisah.

## Validasi lokal

Laravel/MySQL sintetis lulus 255 tes dengan 2.461 assertions. Empat tes migrasi opt-in dilewati pada suite utama. Tes siklus migrasi lulus terpisah pada schema kosong. Android lulus 195 tes dan dashboard lulus 93 tes. OpenAPI, lint, typecheck, build dashboard, export Android dan smoke test API lokal lulus. UAT perangkat fisik belum diverifikasi.
