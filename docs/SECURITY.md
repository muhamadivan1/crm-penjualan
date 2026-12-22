# Keamanan dan Kontrol Internal

Dokumen ini mencatat kontrol yang **sudah diterapkan** dan **batasan yang diketahui**. Acuan: OWASP Top 10 (2021), ditambah kontrol internal yang lazim untuk proses penjualan dan pemberian diskon.

## 1. Kontrol keamanan aplikasi

| Risiko (OWASP)             | Kontrol                                                                                                                                         | Lokasi                                               |
| -------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- |
| A01 Broken Access Control  | Rute khusus manajer dikelompokkan dengan middleware `role:manager`; izin per data di Policy; tombol di UI hanya muncul bila `can.*` dari server | `routes/web.php`, `app/Policies`                     |
| A01                        | Sales tidak bisa membuka deal/penawaran sales lain walau menebak URL (403), dan tidak bisa mengirim `owner_id` saat membuat deal                | `DealPolicy`, `QuotationPolicy`, `DealRequest`       |
| A01                        | Kontak dan deal yang dipilih di form dicek milik pelanggan yang sama (mencegah menempelkan id milik data lain)                                  | `DealRequest::after`, `ActivityRequest::after`       |
| A02 Cryptographic Failures | Password di-hash bcrypt (cast `hashed`), cookie dienkripsi                                                                                      | `User` model, middleware bawaan                      |
| A03 Injection              | Query lewat Eloquent/Query Builder dengan parameter binding. Ekspresi mentah (`DB::raw`) tidak memakai input pengguna                           | Service & controller                                 |
| A03 XSS                    | Vue meng-escape semua interpolasi, tidak ada `v-html`                                                                                           | `resources/js`                                       |
| A03 CSV/formula injection  | Sel teks yang diawali `=`, `+`, `-`, `@`, tab, atau CR diberi awalan `'` (dites dengan judul deal `=HYPERLINK(...)`)                            | `ReportController::safeCell`                         |
| A04 Insecure Design        | Total penawaran dihitung server; nilai dari browser diabaikan. Transisi status ilegal ditolak walau request dikirim manual                      | `QuotationService`, `DealStage::canMoveTo`           |
| A04                        | Optimistic locking mencegah perubahan dari halaman basi menimpa data terbaru                                                                    | `DealService::guardedUpdate`                         |
| A05 Misconfiguration       | `APP_DEBUG=false` di Docker, header `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `server_tokens off`                         | `docker-compose.yml`, `docker/nginx.conf`            |
| A05                        | `Model::shouldBeStrict()` di luar produksi (lazy loading, atribut tak dikenal, mass assignment diam-diam)                                       | `AppServiceProvider`                                 |
| A07 Auth Failures          | 5 percobaan gagal per email + IP, pesan error umum, regenerasi sesi setelah login, akun nonaktif ditolak                                        | `Auth\LoginController`                               |
| A07                        | Password minimal 8 karakter berisi huruf dan angka; ganti password wajib password lama                                                          | `UserRequest`, `ProfileController`                   |
| A08 Integrity              | CSRF aktif untuk semua request yang mengubah data                                                                                               | Middleware bawaan                                    |
| A09 Logging                | Riwayat tahap deal append-only (siapa, kapan, dari/ke tahap, nilai, catatan); jejak waktu di setiap penawaran                                   | `deal_stage_histories`, kolom `*_at` di `quotations` |

## 2. Kontrol internal proses penjualan

| Risiko bisnis                                         | Kontrol                                                                                            |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| Diskon berlebihan menggerus margin                    | Diskon baris di atas batas wajib disetujui manajer; maksimal 50% sama sekali                       |
| Sales menyetujui diskonnya sendiri                    | Persetujuan hanya oleh manajer, dan **pembuat penawaran tidak boleh menyetujui** (pemisahan tugas) |
| Nilai penjualan dilaporkan lebih besar dari kenyataan | Deal hanya bisa Menang lewat penawaran yang diterima; nilai dikunci = total dokumen                |
| Deal kalah "disembunyikan" lalu dibuka lagi diam-diam | Kalah wajib beralasan, hanya manajer yang bisa membuka kembali, semua tercatat di riwayat          |
| Penawaran lama dipakai dengan harga kedaluwarsa       | Masa berlaku diperiksa saat kirim & terima; penjadwal menandai kedaluwarsa                         |
| Dua penawaran sama-sama diterima                      | Baris deal dikunci saat penerimaan; penawaran lain dibatalkan otomatis                             |
| Dua sales mengejar pelanggan yang sama                | Nama pelanggan unik; detail pelanggan menampilkan jumlah deal milik sales lain                     |
| Perubahan tarif pajak/harga mengubah dokumen lama     | Tarif PPN dan harga disalin ke dokumen saat dibuat                                                 |

## 3. Rahasia dan konfigurasi

- `.env` tidak di-commit, hanya `.env.example`.
- `APP_KEY` dibuat per lingkungan (`php artisan key:generate`).
- Password akun contoh `Password123` hanya untuk seeder. Jangan menjalankan seeder di produksi.

## 4. Batasan yang diketahui

| Batasan                                                               | Rencana                                                             |
| --------------------------------------------------------------------- | ------------------------------------------------------------------- |
| Belum ada 2FA                                                         | Laravel Fortify bila dibutuhkan                                     |
| Belum ada Content-Security-Policy                                     | CSP dengan nonce Vite                                               |
| Persetujuan diskon satu tingkat (belum ada batas nominal ke direktur) | Tambah aturan: total di atas X atau diskon di atas Y → direktur     |
| Perubahan data pelanggan/produk belum masuk log audit tersendiri      | Tambah tabel `audit_logs` atau paket activity log                   |
| HTTPS tidak diatur di dalam kontainer                                 | Pakai reverse proxy dengan TLS dan set `SESSION_SECURE_COOKIE=true` |

## 5. Melaporkan celah

Laporkan lewat GitHub Issues berlabel `security` tanpa detail eksploit di judul, atau hubungi pemilik repositori secara pribadi.
