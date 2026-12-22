# Strategi dan Hasil Testing

## 1. Piramida tes

| Lapisan            | Alat                            | Jumlah | Database                    | Yang diuji                                                                                                          |
| ------------------ | ------------------------------- | ------ | --------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Unit (PHP)         | Pest 4                          | 6      | Tidak ada                   | Rumus total penawaran, aturan tahap deal & status penawaran                                                         |
| Feature (PHP)      | Pest 4 + `RefreshDatabase`      | 68     | MySQL `crm_test`            | Pipeline, optimistic locking, penawaran & persetujuan, aktivitas, pelanggan, laporan, hak akses, admin, autentikasi |
| Unit/komponen (JS) | Vitest + Vue Test Utils + jsdom | 21     | Tidak ada                   | Format, rumus total (angka sama dengan PHP), komponen, port aturan bisnis mode demo                                 |
| End-to-end         | Playwright (Chromium)           | 5      | MySQL `crm` (di-seed ulang) | Alur nyata di browser terhadap `php artisan serve`                                                                  |

Total **100 tes otomatis** (jumlah Pest termasuk baris dataset), ditambah Laravel Pint, ESLint, Prettier, dan `vue-tsc`.

### Mengapa tes memakai MySQL, bukan SQLite

Aplikasi bergantung pada perilaku MySQL: `lockForUpdate()` saat penerimaan penawaran, `UPDATE ... WHERE lock_version = ?` untuk optimistic locking, `DATEDIFF` di laporan, dan kolom `UNSIGNED`. SQLite tidak punya kunci baris dan fungsinya berbeda, jadi tes lokal dan CI memakai MySQL 8.

### Data dibuat lewat service

Helper di `tests/Pest.php` (`makeDeal`, `makeQuotation`, `makeSentQuotation`) membuat data lewat `DealService` dan `QuotationService`, sehingga riwayat tahap, nomor dokumen, dan total terbentuk seperti pemakaian nyata. Waktu dibekukan dengan `freezeAt()` untuk tes yang bergantung tanggal (nomor dokumen, kedaluwarsa, tab agenda).

## 2. Daftar skenario

### Unit

- **QuotationCalculator:** total baris setelah diskon dengan pembulatan rupiah, subtotal/diskon/PPN/total, PPN dibulatkan setengah ke atas
- **DealStage & QuotationStatus:** hanya tahap terbuka yang bisa dipindah dan tidak pernah langsung ke Menang, peluang naik per tahap, status penawaran yang masih berjalan

### Feature: DealPipelineTest

- sales membuat deal: nomor `DL-202612-0001`, dirinya pemilik, riwayat pertama tercatat
- sales tidak bisa menentukan pemilik deal; manajer bisa, dan sales tujuan mendapat notifikasi
- kontak deal harus milik pelanggan yang sama
- pindah tahap menaikkan `lock_version` dan mencatat riwayat
- **perubahan dari halaman basi ditolak** (dua "tab" dengan versi yang sama)
- tidak bisa dimenangkan lewat geser tahap
- kalah wajib beralasan dan membatalkan penawaran yang masih berjalan; deal tertutup tidak bisa diubah sales
- hanya manajer yang bisa membuka kembali deal kalah
- reassign memindahkan aktivitas yang belum selesai (riwayat yang sudah selesai tetap atas nama pengerjanya)
- sales tidak bisa melihat/mengubah deal sales lain (403)
- papan kanban hanya menampilkan deal terbuka milik sales, total per kolom benar
- riwayat tahap tidak bisa diubah atau dihapus

### Feature: QuotationFlowTest

- total dihitung server, nilai `total` dari browser diabaikan
- diskon ≤ 10% langsung siap dikirim; diskon > 10% menunggu dan manajer diberi tahu
- sales tidak bisa menyetujui; manajer tidak bisa menyetujui penawarannya sendiri, manajer lain bisa
- dikembalikan ke draf dengan catatan, lalu direvisi dan diajukan ulang
- hanya draf yang bisa diubah; produk dobel dan diskon > 50% ditolak
- dikirim memajukan deal ke Proposal dan menyamakan nilai deal
- diterima memenangkan deal (nilai = total), penawaran lain batal, manajer diberi tahu
- kedaluwarsa tidak bisa diterima dan ditandai oleh `quotations:expire`
- ditolak pelanggan tidak menutup deal; revisi membuat draf baru dengan nomor baru
- deal tertutup tidak bisa dibuatkan penawaran; sales lain tidak bisa melihat/mencetak

### Feature: ActivityTest, CustomerTest

- aktivitas dibuat atas nama pengguna login; selesai sekaligus menjadwalkan follow-up berikutnya
- hasil wajib diisi; aktivitas orang lain tidak bisa diselesaikan
- pengelompokan tab terlambat/hari ini/mendatang/selesai beserta hitungannya
- `activities:remind-overdue` mengirim **satu** notifikasi ringkas per sales
- sales yang membuat pelanggan otomatis menjadi pemilik; nama dobel ditolak
- sales tidak bisa mengubah pelanggan sales lain tetapi tetap bisa melihatnya
- satu kontak utama per pelanggan; deal sales lain disembunyikan dari detail pelanggan

### Feature: DashboardAndReportTest, AccessControlTest, AdminTest, AuthTest

- dashboard sales: pencapaian target, pipeline tertimbang miliknya saja
- dashboard manajer: peringkat sales dan antrean persetujuan
- laporan: win rate, alasan kalah, kinerja per sales
- CSV aman dari formula injection (`=HYPERLINK(...)` menjadi `'=HYPERLINK(...)`)
- target bulanan disimpan (upsert) hanya untuk sales
- matriks hak akses per peran (11 kasus) dan tamu diarahkan ke login (5 URL)
- kelola pengguna & produk, perubahan harga tidak mengubah penawaran lama
- login, password salah, akun nonaktif, kunci setelah 5 kali gagal, logout, ganti password

### Vitest

- `quotation.test.ts`: angka yang **sama persis** dengan `QuotationCalculatorTest.php`
- `components.test.ts`: `StatusBadge`, `ProgressBar`, `QuotationLinesEditor` (pratinjau total, harga terisi saat memilih produk, peringatan diskon, tambah/hapus baris)
- `demo-domain.test.ts`: aturan mode demo (lock_version, transaksi rollback, persetujuan, menang, kedaluwarsa, pipeline tertimbang)
- `format.test.ts`: rupiah, persen, bulan, tanggal

### Playwright

1. **sales-flow:** sales membuat deal → penawaran diskon 15% (pratinjau Rp 67.932.000) → manajer menyetujui dari dashboard → sales menandai terkirim → diterima → deal Menang dengan nilai yang sama
2. **access:** sales tidak melihat menu manajer dan mendapat 403 di laporan; manajer membuka laporan & target
3. **kanban:** memindah deal lewat pilihan "Pindah ke" (tanpa drag)
4. **optimistic locking:** dua tab, tab kedua mendapat pesan "baru saja diubah pengguna lain" dan kartu tetap di tahap terbaru

## 3. Hasil terakhir

| Perintah                 | Hasil                      |
| ------------------------ | -------------------------- |
| `vendor/bin/pest`        | 74 passed (311 assertions) |
| `npm test`               | 21 passed                  |
| `npx playwright test`    | 5 passed                   |
| `vendor/bin/pint --test` | lulus                      |
| `npm run lint`           | 0 masalah                  |
| `npm run format:check`   | lulus                      |
| `npm run typecheck`      | lulus                      |

Diverifikasi juga dari salinan bersih hasil `git clone` (instal ulang dependensi, build, lalu semua tes).

## 4. Cara menjalankan

```bash
# sekali saja: database tes
mysql -uroot -e "CREATE DATABASE crm_test; GRANT ALL ON crm_test.* TO 'crm'@'localhost';"

vendor/bin/pest                     # PHP
npm test                            # Vitest
npm run build && npx playwright test   # E2E (database crm di-seed ulang otomatis)
# tanpa unduhan browser Playwright:
PW_CHROMIUM_PATH=/usr/bin/google-chrome npx playwright test
```

Di CI, semua langkah di atas berjalan otomatis setiap push dan pull request (`.github/workflows/ci.yml`).
