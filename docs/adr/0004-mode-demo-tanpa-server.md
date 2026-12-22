# ADR-0004: Mode demo tanpa server untuk portofolio

- Status: Diterima
- Tanggal: 2026-12-22

## Konteks

Perekrut ingin mencoba aplikasi tanpa memasang PHP & MySQL. Hosting Laravel gratis yang stabil sulit didapat, sedangkan GitHub Pages dan artefak Claude hanya bisa menyajikan file statis.

## Keputusan

Membuat **mode demo** yang memakai **halaman Vue yang sama persis**, tetapi request Inertia dijawab di browser:

- `resources/js/demo/domain.ts`: salinan aturan `DealService`, `QuotationService`, `SalesMetrics`, dan `Present`.
- `resources/js/demo/server.ts`: meniru tiap controller (routing, validasi, Policy), menghasilkan props dengan bentuk yang sama.
- `resources/js/demo/snapshot.json`: data hasil seeder diekspor dengan `php artisan demo:export`; tanggal digeser per minggu saat demo dibuka agar tetap terasa "hari ini".
- Data perubahan disimpan di `localStorage` browser masing-masing; tombol Reset mengembalikan data awal.
- Dibangun menjadi satu file HTML (`npm run build:demo`) dan dipublikasikan otomatis lewat workflow `demo-pages.yml`.

## Konsekuensi

- (+) Demo bisa dicoba dalam satu klik, dengan alur nyata (persetujuan diskon, kanban, laporan).
- (+) Aturan bisnis versi TypeScript dites di `__tests__/demo-domain.test.ts` agar tetap sama dengan Pest.
- (−) Aturan bisnis ada di dua bahasa. Sumber kebenaran tetap Laravel; demo hanya untuk peragaan, bukan dipakai produksi.
