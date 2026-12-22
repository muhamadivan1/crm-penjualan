# ADR-0002: Nilai uang disimpan sebagai rupiah utuh (BIGINT)

- Status: Diterima
- Tanggal: 2026-12-22

## Konteks

Penawaran melibatkan perkalian kuantitas × harga, diskon persen, dan PPN. Angka yang tampil di form (dihitung JavaScript), yang disimpan server (PHP), dan yang dijumlahkan di laporan (MySQL) harus **sama persis**. Tipe float rawan selisih pembulatan (mis. `0.1 + 0.2`), sedangkan DECIMAL di PHP terbaca sebagai string sehingga mudah tercampur dengan float.

## Keputusan

- Semua kolom uang (`price`, `amount`, `subtotal`, `tax_amount`, `total`, target) bertipe **BIGINT UNSIGNED** dalam rupiah utuh. Rupiah tidak memakai sen dalam transaksi B2B sehari-hari.
- Pembulatan hanya di dua tempat: **per baris** (`round(qty × harga × (100 − diskon) / 100)`) dan **sekali untuk PPN**. Setengah dibulatkan ke atas.
- Rumus berada di `App\Services\QuotationCalculator` (fungsi murni) dan disalin ke `resources/js/lib/quotation.ts`. Keduanya dites dengan angka yang sama.
- Persentase (diskon, tarif PPN) disimpan sebagai `DECIMAL(5,2)`.

## Konsekuensi

- (+) Penjumlahan di SQL dan PHP selalu tepat; tidak ada "selisih Rp 1" antara layar dan dokumen.
- (+) Tarif PPN disalin ke tiap penawaran (`tax_rate`), jadi perubahan regulasi tidak mengubah dokumen lama.
- (−) Bila nanti perlu mata uang dengan pecahan (USD), kolom perlu disimpan dalam satuan terkecil (sen) dan ditambah kolom mata uang.
