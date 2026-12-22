# ADR-0003: Optimistic locking untuk perubahan tahap deal

- Status: Diterima
- Tanggal: 2026-12-22

## Konteks

Deal bisa diubah dari papan kanban oleh pemiliknya, oleh manajer, atau dari dua tab yang sama-sama terbuka. Tanpa pengaman, perubahan terakhir menimpa perubahan sebelumnya tanpa ada yang sadar (_lost update_). Contoh: manajer memindah deal ke Negosiasi, lalu sales yang masih memegang halaman lama menggeser kartu yang sama ke Proposal.

Pilihan yang dipertimbangkan:

1. **Pessimistic locking** (`SELECT ... FOR UPDATE`): hanya melindungi selama satu transaksi. Tidak mencegah pengguna yang mengambil keputusan berdasarkan halaman yang dibuka 10 menit lalu.
2. **Last write wins**: paling sederhana, tetapi justru masalah yang ingin dihindari.
3. **Optimistic locking** dengan kolom versi.

## Keputusan

Menambah kolom `deals.lock_version`. Setiap perubahan lewat `DealService` menjalankan `UPDATE ... WHERE id = ? AND lock_version = ?` sambil menaikkan versinya. Bila 0 baris berubah, `StaleDealException` dilempar dan pengguna dikembalikan ke halaman sebelumnya dengan pesan "Deal ... baru saja diubah pengguna lain". Halaman otomatis memuat data terbaru.

Untuk penerimaan penawaran (yang mengubah deal sekaligus beberapa penawaran), dipakai **tambahan** `lockForUpdate()` pada baris deal di dalam transaksi, karena di sana dua request berlomba dalam hitungan milidetik.

## Konsekuensi

- (+) Tidak ada perubahan yang hilang diam-diam; diuji di Pest dan di Playwright (dua tab).
- (+) Tidak ada kunci yang ditahan lama, jadi tidak menimbulkan antrean/deadlock.
- (−) Pengguna sesekali harus mengulang aksinya setelah halaman dimuat ulang. Untuk CRM ini dapat diterima karena konflik jarang terjadi.
