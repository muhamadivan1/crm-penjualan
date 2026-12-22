# Product Requirements Document: CRM Penjualan

| Item     | Isi                                                    |
| -------- | ------------------------------------------------------ |
| Produk   | CRM Penjualan (pipeline, penawaran, follow-up, target) |
| Versi    | 1.0.0                                                  |
| Penyusun | Muhamad Ivan Fadilah                                   |
| Status   | Selesai dibangun (proyek portofolio)                   |

## 1. Latar belakang

**PT Solusi Digital Nusantara** (fiktif) menjual lisensi perangkat lunak (ERP, POS, HRIS, CRM) beserta jasa implementasinya ke perusahaan. Tim penjualan terdiri dari satu manajer, satu supervisor, dan empat sales. Sebelum aplikasi ini:

- Daftar prospek disimpan di Excel masing-masing sales. Manajer meminta rekap setiap Jumat lewat WhatsApp, dan angkanya berbeda-beda tergantung siapa yang mengisi.
- Penawaran dibuat dari template Word. Diskon ditentukan sales sendiri, sering baru ketahuan manajer setelah pelanggan setuju.
- Follow-up bergantung pada ingatan. Penawaran yang sudah dikirim sering tidak ditanyakan lagi sampai pelanggan memilih kompetitor.
- Dua sales pernah mendekati perusahaan yang sama dengan harga berbeda.
- Target bulanan ditetapkan, tetapi pencapaian baru diketahui saat tutup bulan.

## 2. Tujuan

| Tujuan                                       | Ukuran keberhasilan                                                       |
| -------------------------------------------- | ------------------------------------------------------------------------- |
| Pipeline terlihat nyata setiap saat          | Manajer melihat nilai pipeline dan perkiraan pendapatan tanpa minta rekap |
| Diskon terkendali                            | 100% penawaran dengan diskon di atas batas melewati persetujuan manajer   |
| Tidak ada follow-up yang hilang              | Setiap sales melihat agenda terlambat & hari ini; ada pengingat otomatis  |
| Nilai deal menang bisa dipertanggungjawabkan | Nilai deal menang selalu sama dengan total penawaran yang diterima        |
| Evaluasi kinerja berbasis data               | Win rate, siklus penjualan, dan alasan kalah tersedia per periode         |

## 3. Persona

| Persona                     | Kebutuhan                                                                                    |
| --------------------------- | -------------------------------------------------------------------------------------------- |
| **Rina, Manajer Penjualan** | Melihat pipeline tim, menyetujui diskon, menetapkan target, membaca laporan, mengatur akun   |
| **Hendra, Supervisor**      | Sama dengan manajer; juga menjadi penyetuju kedua bila penawaran dibuat oleh manajer sendiri |
| **Fajar, Sales korporat**   | Mencatat peluang, membuat penawaran cepat, tahu apa yang harus difollow-up hari ini          |

## 4. Ruang lingkup

**Termasuk:** pelanggan & kontak, deal & pipeline kanban, riwayat tahap, penawaran harga (buat, revisi, ajukan, setujui/kembalikan, kirim, diterima/ditolak, kedaluwarsa, batal, cetak), aktivitas follow-up, target bulanan, dashboard, laporan & ekspor CSV, notifikasi dalam aplikasi, pengelolaan pengguna & produk, mode demo tanpa server.

**Tidak termasuk (versi ini):** pengiriman email penawaran langsung dari aplikasi, integrasi WhatsApp, faktur & pembayaran (bagian modul akuntansi/ERP), multi-mata uang, impor data dari Excel, aplikasi mobile native.

## 5. Kebutuhan fungsional

| ID   | Kebutuhan                                                                                                                  | Peran                          |
| ---- | -------------------------------------------------------------------------------------------------------------------------- | ------------------------------ |
| F-01 | Login dengan email & password, dibatasi 5 percobaan gagal per menit                                                        | Semua                          |
| F-02 | Mengelola pelanggan (kode otomatis `CUS-0001`), nama perusahaan tidak boleh dobel                                          | Semua                          |
| F-03 | Mengelola kontak pelanggan; hanya satu kontak utama per pelanggan                                                          | Pemilik akun, manajer          |
| F-04 | Membuat deal (nomor `DL-YYYYMM-NNNN`), sales otomatis menjadi pemilik; manajer bisa memilih pemilik                        | Semua                          |
| F-05 | Papan kanban 4 tahap terbuka; pindah tahap dengan drag atau pilihan "Pindah ke"                                            | Pemilik, manajer               |
| F-06 | Menandai deal kalah dengan alasan wajib                                                                                    | Pemilik, manajer               |
| F-07 | Membuka kembali deal kalah                                                                                                 | Manajer                        |
| F-08 | Memindahkan deal ke sales lain beserta aktivitas yang belum selesai                                                        | Manajer                        |
| F-09 | Membuat penawaran (nomor `QUO-YYYYMM-NNNN`) dari deal, total & PPN dihitung server                                         | Pemilik, manajer               |
| F-10 | Mengajukan penawaran; diskon > batas menunggu persetujuan manajer                                                          | Pemilik, manajer               |
| F-11 | Menyetujui atau mengembalikan penawaran dengan catatan                                                                     | Manajer (bukan pembuat)        |
| F-12 | Menandai penawaran terkirim, diterima, atau ditolak pelanggan; membuat revisi dari penawaran final                         | Pemilik, manajer               |
| F-13 | Mencetak penawaran / menyimpan PDF dari browser                                                                            | Yang boleh melihat             |
| F-14 | Menjadwalkan & menyelesaikan aktivitas (telepon, pertemuan, email, tugas) + follow-up berikutnya                           | Semua                          |
| F-15 | Menetapkan target bulanan per sales                                                                                        | Manajer                        |
| F-16 | Dashboard: target vs menang, pipeline per tahap, perkiraan pendapatan, agenda, penawaran menunggu persetujuan              | Semua (isi menyesuaikan peran) |
| F-17 | Laporan win rate, siklus penjualan, alasan kalah, kinerja per sales, ekspor CSV deal                                       | Manajer                        |
| F-18 | Notifikasi: deal diserahkan, persetujuan dibutuhkan, disetujui/dikembalikan, kedaluwarsa, deal menang, follow-up terlambat | Sesuai konteks                 |
| F-19 | Mengelola katalog produk & harga standar                                                                                   | Manajer                        |
| F-20 | Mengelola pengguna (tanpa registrasi mandiri)                                                                              | Manajer                        |

## 6. Aturan bisnis

| ID    | Aturan                                                                                                                               |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------ |
| BR-01 | Sales hanya bisa melihat dan mengubah deal & penawaran miliknya. Data pelanggan bisa dilihat semua sales                             |
| BR-02 | Tahap terbuka bisa dipindah maju atau mundur. **Menang hanya lewat penawaran yang diterima**                                         |
| BR-03 | Pindah tahap ditolak bila deal sudah diubah orang lain sejak halaman dibuka (`lock_version` berbeda)                                 |
| BR-04 | Deal kalah wajib punya alasan; semua penawaran yang masih berjalan pada deal itu dibatalkan otomatis                                 |
| BR-05 | Riwayat tahap tidak bisa diubah atau dihapus                                                                                         |
| BR-06 | Total penawaran dihitung server: `baris = qty × harga × (100 − diskon%) / 100` (dibulatkan per baris), PPN dari total setelah diskon |
| BR-07 | Diskon baris maksimal 50%. Diskon tertinggi > batas (default 10%) → wajib persetujuan manajer                                        |
| BR-08 | Manajer tidak boleh menyetujui penawaran buatannya sendiri                                                                           |
| BR-09 | Hanya penawaran draf yang bisa diubah; produk yang sama tidak boleh muncul dua kali                                                  |
| BR-10 | Penawaran dikirim → deal di Prospek/Kualifikasi otomatis maju ke Proposal dan nilainya mengikuti total penawaran                     |
| BR-11 | Penawaran diterima → deal Menang dengan nilai = total penawaran; penawaran lain pada deal itu dibatalkan                             |
| BR-12 | Penawaran yang lewat masa berlaku tidak bisa dikirim/diterima dan ditandai kedaluwarsa oleh penjadwal                                |
| BR-13 | Tarif PPN disalin ke dokumen saat dibuat, sehingga perubahan tarif tidak mengubah penawaran lama                                     |
| BR-14 | Perubahan harga standar produk tidak mengubah penawaran yang sudah dibuat                                                            |
| BR-15 | Pencapaian target dihitung dari deal yang **ditutup menang** pada bulan tersebut                                                     |

## 7. Kebutuhan non-fungsional

| Aspek           | Kebutuhan                                                                                 |
| --------------- | ----------------------------------------------------------------------------------------- |
| Keamanan        | CSRF, password di-hash (bcrypt), rate limit login, otorisasi di server (Policy), CSV aman |
| Integritas data | Uang disimpan sebagai rupiah utuh (BIGINT), transaksi database, optimistic locking        |
| Kinerja         | Halaman daftar dipaginasi; ringkasan memakai agregasi SQL (tanpa N+1, dijaga strict mode) |
| Aksesibilitas   | Label form, `aria-*`, alternatif drag & drop via pilihan "Pindah ke", kontras warna cukup |
| Responsif       | Bisa dipakai di laptop dan ponsel (sidebar menjadi menu)                                  |
| Lokalisasi      | Bahasa Indonesia, zona waktu Asia/Jakarta, format Rupiah                                  |
| Kualitas        | Tes otomatis di CI (Pest, Vitest, Playwright), linting & format                           |

## 8. Kriteria penerimaan (contoh)

1. **Given** sales membuat penawaran dengan diskon 15%, **when** diajukan, **then** status "Menunggu Persetujuan" dan semua manajer selain pembuat menerima notifikasi.
2. **Given** dua tab membuka deal yang sama, **when** tab pertama memindah tahap lalu tab kedua mencoba memindah, **then** tab kedua mendapat pesan "baru saja diubah pengguna lain" dan data tidak tertimpa.
3. **Given** penawaran terkirim, **when** ditandai diterima, **then** deal Menang, nilai deal = total penawaran, penawaran lain dibatalkan, dan manajer mendapat notifikasi.
4. **Given** deal dipindah ke Kalah tanpa alasan, **then** sistem menolak dengan pesan "Pilih alasan deal kalah."
5. **Given** sales membuka deal milik sales lain lewat URL, **then** server menjawab 403.

## 9. Risiko & mitigasi

| Risiko                                    | Mitigasi                                                            |
| ----------------------------------------- | ------------------------------------------------------------------- |
| Sales enggan mencatat aktivitas           | Form ringkas, follow-up berikutnya bisa dijadwalkan sekaligus       |
| Angka total berbeda antara layar & server | Rumus yang sama di PHP dan TypeScript, dites dengan angka yang sama |
| Manajer menjadi bottleneck persetujuan    | Batas diskon bisa diatur; ada dua manajer; antrean di dashboard     |
