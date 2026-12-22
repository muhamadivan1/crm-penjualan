# Deployment

> **Status pengujian:** konfigurasi Docker sudah divalidasi dengan `docker compose config`, tetapi **image belum pernah di-build dan dijalankan** di lingkungan pembuat (tidak ada Docker daemon). Jalur yang teruji penuh adalah instalasi manual (bagian 3), yang juga dipakai CI dan tes E2E.

## 1. Gambaran

| Komponen        | Keterangan                                                                                            |
| --------------- | ----------------------------------------------------------------------------------------------------- |
| Image `app`     | Multi-stage: `composer:2` → `node:22-alpine` (build Vite) → `php:8.3-fpm-alpine` + Nginx + Supervisor |
| Proses di `app` | `php-fpm`, `nginx`, `php artisan schedule:work`, dikelola Supervisor                                  |
| Entrypoint      | `config:cache`, `route:cache`, `view:cache`, lalu `migrate --force` setiap start                      |
| Database        | `mysql:8.0` dengan volume `mysql`                                                                     |

## 2. Docker Compose

```bash
git clone https://github.com/muhamadivan1/crm-penjualan.git && cd crm-penjualan
export APP_KEY="base64:$(openssl rand -base64 32)"
docker compose up -d --build
docker compose exec app php artisan db:seed --force   # opsional: data contoh
```

Buka `http://localhost:8080`, masuk dengan `manager@crm.test` / `Password123`.

Untuk produksi:

1. Hapus `COMPOSER_FLAGS: ''` di `docker-compose.yml` agar image memakai `--no-dev`.
2. Ganti semua password di `docker-compose.yml` (lebih baik lewat secret manager).
3. Pasang reverse proxy dengan TLS di depan port 8080, set `APP_URL=https://…` dan `SESSION_SECURE_COOKIE=true`.
4. Jangan jalankan seeder. Buat akun manajer pertama dengan `php artisan tinker`:

```php
App\Models\User::create(['name' => 'Manajer Penjualan', 'email' => 'sales.manager@kantor.co.id', 'role' => 'manager', 'password' => 'GantiPasswordKuat1']);
```

## 3. Server biasa (tanpa Docker)

Prasyarat: PHP 8.3 + `pdo_mysql`, `intl`, `mbstring`, Composer 2, Node 22 (untuk build), MySQL 8, Nginx/Apache.

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
# isi DB_*, APP_URL, APP_ENV=production, APP_DEBUG=false
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Document root ke `public/`. `storage/` dan `bootstrap/cache/` harus bisa ditulis web server.

### Penjadwal

```cron
* * * * * cd /var/www/crm-penjualan && php artisan schedule:run >> /dev/null 2>&1
```

Menjalankan `quotations:expire` setiap hari pukul 00.10 dan `activities:remind-overdue` setiap Senin–Jumat pukul 07.30.

## 4. Variabel lingkungan penting

| Variabel                          | Default        | Keterangan                                                      |
| --------------------------------- | -------------- | --------------------------------------------------------------- |
| `APP_TIMEZONE`                    | `Asia/Jakarta` | Zona waktu nomor dokumen, laporan harian, pengingat             |
| `APP_LOCALE`                      | `id`           | Bahasa pesan validasi                                           |
| `CRM_DISCOUNT_APPROVAL_THRESHOLD` | `10`           | Diskon baris (persen) di atas angka ini wajib disetujui manajer |
| `CRM_TAX_RATE`                    | `11`           | Tarif PPN (persen) yang disalin ke setiap penawaran baru        |
| `DB_*`                            |                | Koneksi MySQL                                                   |
| `SESSION_DRIVER`                  | `database`     | Sesi di tabel `sessions`                                        |

Daftar satuan barang dan batas baris dokumen ada di `config/inventory.php`.

## 5. Demo statis di GitHub Pages

Workflow `.github/workflows/demo-pages.yml` membangun mode demo (`npm run build:demo`) dan menerbitkannya ke GitHub Pages setiap push ke `main`.

Aktifkan sekali: **Settings → Pages → Build and deployment → Source: GitHub Actions**. Setelah workflow hijau, demo ada di `https://muhamadivan1.github.io/crm-penjualan/`.

Bila data contoh atau rute berubah:

```bash
php artisan migrate:fresh --seed
npm run demo:snapshot                                  # php artisan demo:export
php artisan ziggy:generate resources/js/demo/ziggy.js  # bila rute berubah
npm run build:demo                                     # cek demo/dist/index.html
```

## 6. CI

`.github/workflows/ci.yml` di setiap push dan pull request:

1. **quality**: Pint, ESLint, Prettier, `vue-tsc`, build mode demo.
2. **tests**: service MySQL 8, build Vite, Pest, Vitest, Playwright (laporan HTML diunggah bila gagal).
