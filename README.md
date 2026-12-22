# CRM Penjualan

Aplikasi **CRM penjualan B2B** untuk tim sales: pipeline deal di **papan kanban**, **penawaran harga** dengan **persetujuan diskon** oleh manajer, agenda **follow-up**, **target bulanan** per sales, serta dashboard dan laporan **win rate**.

Dibangun dengan **Laravel 13 + Inertia.js v3 + Vue 3 (TypeScript) + MySQL 8 + Tailwind CSS v4**, dites dengan **Pest, Vitest, dan Playwright**, dan siap jalan di **Docker** serta **GitHub Actions**.

> _English summary:_ A B2B sales CRM built with Laravel 13, Inertia v3, Vue 3 + TypeScript and MySQL 8. Deals move through a Kanban pipeline with optimistic locking (a `lock_version` column, so two people dragging the same card never silently overwrite each other) and an append-only stage history. Quotations are priced server-side in integer rupiah with VAT, and any line discount above a configurable threshold needs a manager's approval (the creator can never approve their own quote). Accepting a quotation is the only way to win a deal, which locks the deal value to the accepted document and cancels competing quotes. It also has follow-up activities with overdue reminders, monthly targets, weighted forecast, win-rate and lost-reason reports, printable quotations and CSV export with formula-injection protection. 74 Pest tests run against real MySQL, plus Vitest and Playwright suites.

![Dashboard manajer](docs/screenshots/02-dashboard.png)

## Coba demonya

- **Demo online (tanpa server):** setelah GitHub Pages diaktifkan, demo ada di `https://muhamadivan1.github.io/crm-penjualan/`. Demo memakai halaman Vue yang sama dengan aplikasi asli, tetapi aturan bisnisnya dijalankan di browser dengan data contoh dari database asli. Lihat [ADR-0004](docs/adr/0004-mode-demo-tanpa-server.md).
- **Jalankan lengkap secara lokal:** lihat [Menjalankan secara lokal](#menjalankan-secara-lokal) atau `docker compose up`.

Akun contoh (password semua `Password123`):

| Peran                | Email              | Nama                                  |
| -------------------- | ------------------ | ------------------------------------- |
| Manajer Penjualan    | `manager@crm.test` | Rina Kusumawati                       |
| Manajer (supervisor) | `hendra@crm.test`  | Hendra Wijaya                         |
| Sales                | `sales@crm.test`   | Fajar Nugraha                         |
| Sales                | `maya@crm.test`    | Maya Lestari                          |
| Sales                | `bayu@crm.test`    | Bayu Pratama (punya penawaran revisi) |
| Sales                | `dewi@crm.test`    | Dewi Anggraini                        |

## Masalah yang diselesaikan

Di banyak perusahaan B2B, data penjualan tersebar di Excel, chat WhatsApp, dan ingatan masing-masing sales. Akibatnya manajer tidak tahu nilai pipeline yang sebenarnya, follow-up terlupa sampai pelanggan pindah ke kompetitor, diskon diberikan tanpa kendali sehingga margin tergerus, dan dua sales bisa mendekati perusahaan yang sama. Aplikasi ini menyatukan pelanggan, deal, penawaran, dan aktivitas di satu tempat, dengan aturan yang dijaga sistem (bukan sekadar kebiasaan).

## Fitur utama

| Fitur                  | Penjelasan singkat                                                                                                            |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Dua peran              | **Manajer Penjualan** dan **Sales**. Sales hanya melihat deal miliknya, dijaga Policy di server                               |
| Pipeline kanban        | Prospek → Kualifikasi → Proposal → Negosiasi. Geser kartu atau pakai pilihan "Pindah ke" (ramah keyboard & layar sentuh)      |
| Optimistic locking     | Kolom `lock_version`: perubahan dari halaman yang sudah basi ditolak dengan pesan jelas, bukan menimpa diam-diam              |
| Riwayat tahap          | Setiap perpindahan tahap tercatat (append-only) beserta pelaku, nilai, dan catatan                                            |
| Penawaran harga        | Nomor otomatis, total & PPN dihitung server dalam rupiah utuh, versi cetak/PDF dengan tanda air "DRAF"                        |
| Persetujuan diskon     | Diskon baris di atas 10% (bisa diatur) wajib disetujui manajer. **Pembuat penawaran tidak bisa menyetujui sendiri**           |
| Menang lewat penawaran | Deal hanya bisa "Menang" lewat penawaran yang diterima; nilai deal dikunci sama dengan total dokumen                          |
| Deal kalah beralasan   | Alasan wajib dipilih (untuk laporan), penawaran yang masih berjalan otomatis dibatalkan; hanya manajer yang bisa membuka lagi |
| Aktivitas follow-up    | Telepon, pertemuan, email, tugas. Selesaikan sambil langsung menjadwalkan follow-up berikutnya                                |
| Target & pencapaian    | Target bulanan per sales, progres di dashboard, peringkat sales                                                               |
| Dashboard & laporan    | Pipeline tertimbang, menang vs target 6 bulan, win rate, siklus penjualan, alasan kalah, ekspor CSV                           |
| Penjadwal              | `quotations:expire` (penawaran kedaluwarsa) dan `activities:remind-overdue` (ringkasan follow-up terlambat)                   |

Tangkapan layar lain ada di [`docs/screenshots`](docs/screenshots).

## Tech stack

| Lapisan       | Teknologi                                                                                 |
| ------------- | ----------------------------------------------------------------------------------------- |
| Backend       | PHP 8.3, Laravel 13, Inertia Laravel v3, Ziggy                                            |
| Frontend      | Vue 3.5 + TypeScript, Inertia Vue v3, Tailwind CSS v4, Chart.js, Lucide icons, Vite 8     |
| Database      | MySQL 8 (InnoDB)                                                                          |
| Testing       | Pest 4 (unit & feature), Vitest + Vue Test Utils, Playwright (E2E)                        |
| Kualitas kode | Laravel Pint, ESLint, Prettier, vue-tsc                                                   |
| DevOps        | Docker (Nginx + PHP-FPM + Supervisor), Docker Compose, GitHub Actions (CI + GitHub Pages) |

## Arsitektur singkat

```mermaid
flowchart LR
    B[Browser<br/>Vue 3 + Inertia] -- "request Inertia" --> R[Routes + Middleware<br/>auth, role]
    R --> C[Controller tipis<br/>+ Form Request + Policy]
    C --> Q[QuotationService<br/>persetujuan, kirim, terima]
    C --> D[DealService<br/>tahap, riwayat, lock_version]
    Q --> D
    Q --> K[QuotationCalculator<br/>rumus total & PPN]
    D --> M[(MySQL 8)]
    Q --> M
    C --> X[SalesMetrics<br/>dashboard & laporan]
    X --> M
    Q --> N[Notifikasi database]
    D --> N
    J[Scheduler] --> Q
    J --> N
```

Perubahan tahap deal **hanya** lewat `DealService` dan siklus penawaran **hanya** lewat `QuotationService`, sehingga aturan bisnis, riwayat, dan notifikasi tidak bisa terlewat. Penjelasan lengkap di [ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Menjalankan secara lokal

Prasyarat: PHP 8.3 (ekstensi `pdo_mysql`, `intl`), Composer 2, Node.js 22, MySQL 8.

```bash
git clone https://github.com/muhamadivan1/crm-penjualan.git
cd crm-penjualan
composer install
npm ci
cp .env.example .env
php artisan key:generate

# buat database dulu, contoh:
# CREATE DATABASE crm; CREATE USER 'crm'@'localhost' IDENTIFIED BY 'secret';
# GRANT ALL ON crm.* TO 'crm'@'localhost';
php artisan migrate --seed   # mensimulasikan ±5 bulan kerja tim sales (± 15 detik)

npm run build                # atau `npm run dev` saat mengembangkan
php artisan serve            # buka http://127.0.0.1:8000
```

Dengan Docker (belum diuji di lingkungan pembuat, lihat [DEPLOYMENT.md](docs/DEPLOYMENT.md)):

```bash
export APP_KEY="base64:$(openssl rand -base64 32)"
docker compose up -d --build                        # buka http://localhost:8080
docker compose exec app php artisan db:seed --force # opsional: data contoh
```

## Testing

```bash
vendor/bin/pest                 # 74 tes unit & feature (butuh DB crm_test)
npm test                        # 21 tes Vitest
npx playwright test             # 5 skenario E2E di browser
vendor/bin/pint --test && npm run lint && npm run format:check && npm run typecheck
```

Strategi dan hasil lengkap ada di [TESTING.md](docs/TESTING.md).

## Dokumentasi

| Dokumen                                      | Isi                                                                                                  |
| -------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| [PRD](docs/PRD.md)                           | Latar belakang, persona, kebutuhan fungsional dan non-fungsional, aturan bisnis, kriteria penerimaan |
| [Arsitektur](docs/ARCHITECTURE.md)           | Lapisan aplikasi, alur pindah tahap & persetujuan, struktur folder                                   |
| [ADR](docs/adr)                              | Keputusan arsitektur: monolith Inertia, uang integer, optimistic locking, mode demo                  |
| [Database](docs/DATABASE.md)                 | ERD dan kamus data                                                                                   |
| [Rute](docs/API.md)                          | Semua rute, method, dan peran yang boleh mengakses                                                   |
| [UML](docs/UML.md)                           | Use case, class, sequence, state, activity, deployment                                               |
| [BPMN](docs/BPMN.md)                         | Proses penjualan as-is dan to-be, file `.bpmn` di [docs/bpmn](docs/bpmn)                             |
| [Testing](docs/TESTING.md)                   | Piramida tes, daftar skenario, cara menjalankan                                                      |
| [Keamanan](docs/SECURITY.md)                 | Kontrol keamanan, kontrol internal, dan batasannya                                                   |
| [Deployment](docs/DEPLOYMENT.md)             | Docker, server biasa, penjadwal, GitHub Pages                                                        |
| [Panduan pengguna](docs/USER_GUIDE.md)       | Cara pakai per peran                                                                                 |
| [Panduan wawancara](docs/INTERVIEW_GUIDE.md) | Cara menjelaskan proyek ini saat interview                                                           |
| [Panduan GitHub](PANDUAN_GITHUB.md)          | Urutan commit dari `git init` sampai push                                                            |

## Struktur folder (ringkas)

```text
app/
├── Enums/            # Role, DealStage (aturan transisi & peluang), QuotationStatus, ActivityType
├── Exceptions/       # StaleDealException (optimistic locking gagal)
├── Http/             # Controller tipis, Form Request, Middleware
├── Models/           # Eloquent model + scope (open, visibleTo, overdue)
├── Policies/         # DealPolicy, QuotationPolicy, CustomerPolicy, ActivityPolicy
├── Services/         # DealService, QuotationService, QuotationCalculator, SalesMetrics
└── Support/          # DocumentNumber, Options (dropdown), Present (bentuk props)
resources/js/
├── pages/            # Halaman Inertia (Vue SFC)
├── components/       # QuotationLinesEditor, ActivityList, LostDealModal, StatusBadge, ...
├── lib/              # format.ts, quotation.ts (salinan rumus total)
├── layouts/          # AppLayout (sidebar, notifikasi)
└── demo/             # Mode demo tanpa server (untuk artefak & GitHub Pages)
tests/                # Pest: Unit, Feature
e2e/                  # Playwright
docs/                 # Semua dokumentasi
```

## Lisensi

[MIT](LICENSE) © 2026 Muhamad Ivan Fadilah
