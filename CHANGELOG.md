# Changelog

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan [Semantic Versioning](https://semver.org/lang/id/).

## [1.0.0] - 2026-12-22

### Ditambahkan

- Pelanggan & kontak (kontak utama tunggal, nama pelanggan unik)
- Deal dengan papan kanban 4 tahap, riwayat tahap append-only, optimistic locking (`lock_version`)
- Deal kalah dengan alasan wajib, buka kembali (manajer), pindah ke sales lain
- Penawaran harga: total & PPN dihitung server dalam rupiah utuh, persetujuan diskon di atas batas, revisi, cetak/PDF
- Penawaran diterima memenangkan deal dengan nilai = total penawaran; penawaran lain dibatalkan
- Aktivitas follow-up dengan tab terlambat/hari ini/mendatang/selesai dan follow-up berikutnya
- Target bulanan, dashboard per peran, laporan win rate, siklus, alasan kalah, ekspor CSV aman
- Command terjadwal `quotations:expire` dan `activities:remind-overdue`
- Seeder yang mensimulasikan ±5 bulan kerja tim
- Mode demo tanpa server untuk artefak dan GitHub Pages
- Tes Pest, Vitest, Playwright; CI GitHub Actions; Docker
