# Arsitektur

## 1. Gambaran umum

CRM Penjualan adalah **monolith Laravel** dengan frontend **Vue 3 lewat Inertia.js**: tidak ada REST API terpisah, controller langsung mengirim props ke halaman Vue. Pilihan ini dijelaskan di [ADR-0001](adr/0001-monolith-inertia.md).

```mermaid
flowchart TB
    subgraph Browser
        V[Halaman Vue + komponen]
        L[lib/quotation.ts<br/>pratinjau total]
    end
    subgraph Laravel
        MW[Middleware: auth, role,<br/>HandleInertiaRequests]
        FR[Form Request<br/>validasi]
        PO[Policy<br/>izin per data]
        CT[Controller tipis]
        DS[DealService]
        QS[QuotationService]
        QC[QuotationCalculator]
        SM[SalesMetrics]
        PR[Support/Present<br/>bentuk props]
        CMD[Command terjadwal]
    end
    DB[(MySQL 8)]
    V -->|Inertia request| MW --> FR --> CT
    CT --> PO
    CT --> DS & QS & SM
    QS --> DS
    QS --> QC
    DS & QS & SM --> DB
    CT --> PR -->|props| V
    CMD --> QS
    CMD --> DB
```

## 2. Lapisan dan tanggung jawab

| Lapisan            | Isi                                                    | Aturan                                                               |
| ------------------ | ------------------------------------------------------ | -------------------------------------------------------------------- |
| Route + middleware | `routes/web.php`, `EnsureRole`                         | Izin kasar per peran (mis. laporan hanya manajer)                    |
| Form Request       | `DealRequest`, `QuotationRequest`, ...                 | Validasi input & pesan Bahasa Indonesia, cek kepemilikan kontak/deal |
| Policy             | `DealPolicy`, `QuotationPolicy`, ...                   | Izin per data (deal milik siapa, penyetuju bukan pembuat)            |
| Controller         | `DealController`, `QuotationController`, ...           | Tipis: panggil service, pilih halaman, pesan flash                   |
| Service            | `DealService`, `QuotationService`, `SalesMetrics`      | Semua aturan bisnis & transaksi database                             |
| Kalkulator         | `QuotationCalculator`                                  | Fungsi murni untuk total penawaran (disalin ke TypeScript)           |
| Enum               | `DealStage`, `QuotationStatus`, `Role`, `ActivityType` | Label, peluang menang, dan aturan transisi di satu tempat            |
| Presenter          | `Support/Present`                                      | Satu bentuk data per jenis baris untuk semua halaman (dan mode demo) |

## 3. Alur penting

### 3.1 Pindah tahap dengan optimistic locking

Papan kanban mengirim tahap tujuan **dan** `lock_version` yang dilihat pengguna. `DealService::moveStage()` menjalankan:

```sql
UPDATE deals SET stage = ?, lock_version = lock_version + 1, ...
WHERE id = ? AND lock_version = ?
```

Jika 0 baris berubah, berarti orang lain sudah mengubah deal itu lebih dulu, maka `StaleDealException` dilempar dan `bootstrap/app.php` mengembalikan pengguna ke halaman sebelumnya dengan pesan error (halaman otomatis memuat data terbaru). Alasan memilih optimistic (bukan `SELECT ... FOR UPDATE`) ada di [ADR-0003](adr/0003-optimistic-locking-deal.md).

```mermaid
sequenceDiagram
    participant A as Tab A
    participant B as Tab B
    participant S as DealService
    participant DB as MySQL
    A->>S: moveStage(proposal, version=3)
    S->>DB: UPDATE ... WHERE lock_version=3
    DB-->>S: 1 baris (version jadi 4)
    B->>S: moveStage(negotiation, version=3)
    S->>DB: UPDATE ... WHERE lock_version=3
    DB-->>S: 0 baris
    S-->>B: StaleDealException → pesan "baru saja diubah"
```

### 3.2 Siklus penawaran

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> pending_approval: ajukan (diskon > batas)
    draft --> approved: ajukan (diskon ≤ batas)
    pending_approval --> approved: manajer lain setuju
    pending_approval --> draft: dikembalikan + catatan
    approved --> sent: tandai terkirim
    sent --> accepted: diterima → deal Menang
    sent --> rejected: ditolak pelanggan
    approved --> expired: lewat masa berlaku
    sent --> expired: lewat masa berlaku
    draft --> cancelled
    pending_approval --> cancelled
    approved --> cancelled
    sent --> cancelled
    accepted --> [*]
```

`QuotationService::accept()` mengunci baris deal (`lockForUpdate`) di dalam transaksi, sehingga dua penawaran pada deal yang sama tidak mungkin sama-sama diterima.

### 3.3 Perhitungan uang

Semua nilai uang disimpan sebagai **BIGINT rupiah utuh** ([ADR-0002](adr/0002-uang-sebagai-integer.md)). Rumus total ada di satu fungsi murni `QuotationCalculator` dan disalin 1:1 ke `resources/js/lib/quotation.ts` untuk pratinjau di form. Kedua sisi dites dengan angka yang sama (`tests/Unit/QuotationCalculatorTest.php` dan `resources/js/__tests__/quotation.test.ts`).

### 3.4 Metrik dashboard & laporan

`SalesMetrics` menerima daftar id sales (`null` = seluruh tim), sehingga kode yang sama dipakai dashboard sales (miliknya) dan manajer (tim). Semua angka dihitung dengan agregasi SQL (`SUM`, `COUNT`, `GROUP BY`), bukan memuat ribuan baris ke PHP.

| Metrik               | Rumus                                                                |
| -------------------- | -------------------------------------------------------------------- |
| Perkiraan pendapatan | Σ nilai deal terbuka × peluang tahap (10/25/50/75%)                  |
| Pencapaian target    | Σ nilai deal Menang yang `closed_at` di bulan itu ÷ target bulan itu |
| Win rate             | menang ÷ (menang + kalah), untuk deal yang **ditutup** pada periode  |
| Siklus rata-rata     | rata-rata `DATEDIFF(closed_at, created_at)` deal menang              |

## 4. Penjadwal

| Command                     | Jadwal            | Fungsi                                                              |
| --------------------------- | ----------------- | ------------------------------------------------------------------- |
| `quotations:expire`         | Setiap hari 00.10 | Penawaran siap kirim/terkirim yang lewat masa berlaku → kedaluwarsa |
| `activities:remind-overdue` | Hari kerja 07.30  | Satu notifikasi ringkas per sales yang punya follow-up terlambat    |

## 5. Mode demo

Folder `resources/js/demo` berisi "server" TypeScript yang meniru controller dan service, memakai halaman Vue yang sama, dan data dari `php artisan demo:export`. Detailnya di [ADR-0004](adr/0004-mode-demo-tanpa-server.md).

## 6. Struktur folder

```text
app/Enums           Role, DealStage, QuotationStatus, ActivityType
app/Exceptions      StaleDealException
app/Http            Controllers (tipis), Requests (validasi), Middleware
app/Models          Customer, Contact, Product, Deal, DealStageHistory, Activity, Quotation, QuotationItem, SalesTarget, User
app/Policies        DealPolicy, QuotationPolicy, CustomerPolicy, ActivityPolicy
app/Services        DealService, QuotationService, QuotationCalculator, SalesMetrics
app/Support         DocumentNumber, Options, Present
app/Console         ExpireQuotations, RemindOverdueActivities, ExportDemoSnapshot
database            migrations, factories, seeders (simulasi ±5 bulan)
resources/js        pages, components, layouts, lib, demo, __tests__
tests               Unit, Feature (Pest)
e2e                 Playwright
```
