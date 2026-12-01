# Checklist GO/NO-GO sebelum enrolment

Catat bukti, SHA, tanggal WIB dan penanggung jawab. Bila kotak wajib belum lengkap, keputusan adalah **NO-GO**.

- [ ] Peneliti utama menandatangani cakupan yang dipakai, lokasi bukti persetujuan, instrumen versi final, dan prosedur pemantauan ketika fitur klinis masih dibatasi.
- [ ] DBA memverifikasi VM, TLS, MySQL khusus, schema, APP_KEY, storage, akses, backup, checksum dan restore. Aktifkan flag hanya pada pilot yang disetujui.
- [ ] Tim IT memverifikasi profil APK pilot, penolakan terhadap API sintetis, penolakan APK UAT terhadap API pilot, dan signer/package yang benar. Instal pada Android fisik, lakukan uji online/offline, restart, pergantian hari, UUID dan receipt. Uji pengingat lokal hanya di UAT selama jadwal operasional belum disahkan.
- [ ] Peneliti/perawat menjalani uji peran dan penugasan, alur enrolment intervensi/kontrol, PIN lifecycle, penguncian histori, audit, dan kerahasiaan kontak.
- [ ] Peneliti mempublikasikan instrumen lewat tindakan eksplisit dengan versi dan provenance yang benar. Pastikan kandidat DO-NOT-PUBLISH dan mirror sintetis tidak aktif.
- [ ] Pengelola data menyetujui kolom CSV, penerima, audit, lokasi arsip, prosedur koreksi, rekonsiliasi antrean saat penutupan dan retensi/penghapusan.
- [ ] Tim penelitian mencatat status Health-ITUES, luaran, insiden, reminder dan eskalasi. Tunda pilot bila protokol mengharuskan fitur yang belum bisa dijalankan secara aman.
