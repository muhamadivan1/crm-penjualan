# Database

MySQL 8, InnoDB, collation `utf8mb4_unicode_ci`. Skema ada di `database/migrations/2026_12_22_000010_create_crm_tables.php`.

## ERD

```mermaid
erDiagram
    users ||--o{ customers : "pemilik akun"
    users ||--o{ deals : "pemilik deal"
    users ||--o{ activities : "mengerjakan"
    users ||--o{ quotations : "membuat"
    users ||--o{ sales_targets : "punya target"
    customers ||--o{ contacts : punya
    customers ||--o{ deals : punya
    customers ||--o{ activities : terkait
    contacts |o--o{ deals : "PIC"
    deals ||--o{ deal_stage_histories : "riwayat tahap"
    deals ||--o{ quotations : punya
    deals |o--o{ activities : terkait
    deals |o--|| quotations : "won_quotation_id"
    quotations ||--o{ quotation_items : berisi
    products ||--o{ quotation_items : dipakai

    users {
        bigint id PK
        string email UK
        string role
        bool is_active
    }
    customers {
        bigint id PK
        string code UK
        string name
        bigint owner_id FK
    }
    contacts {
        bigint id PK
        bigint customer_id FK
        bool is_primary
    }
    products {
        bigint id PK
        string sku UK
        bigint price
    }
    deals {
        bigint id PK
        string number UK
        string stage
        bigint amount
        int lock_version
    }
    deal_stage_histories {
        bigint id PK
        bigint deal_id FK
        string from_stage
        string to_stage
    }
    activities {
        bigint id PK
        string type
        datetime due_at
        datetime done_at
    }
    quotations {
        bigint id PK
        string number UK
        string status
        bigint total
        decimal tax_rate
    }
    quotation_items {
        bigint id PK
        int quantity
        bigint unit_price
        decimal discount_percent
        bigint line_total
    }
    sales_targets {
        bigint id PK
        bigint user_id FK
        char period
        bigint amount
    }
```

## Kamus data

### `deals`

| Kolom                           | Tipe               | Keterangan                                                           |
| ------------------------------- | ------------------ | -------------------------------------------------------------------- |
| `number`                        | varchar(20) UNIQUE | `DL-YYYYMM-NNNN`, dibuat `DocumentNumber::next()` dengan kunci baris |
| `stage`                         | varchar(20)        | prospecting, qualification, proposal, negotiation, won, lost         |
| `amount`                        | BIGINT UNSIGNED    | Estimasi (rupiah). Saat menang = total penawaran yang diterima       |
| `expected_close_date`           | date NULL          | Perkiraan closing; lewat tanggal & masih terbuka → ditandai "lewat"  |
| `lost_reason`, `lost_note`      | varchar NULL       | Wajib saat kalah (alasan dari `config/crm.php`)                      |
| `won_quotation_id`              | FK quotations NULL | Penawaran yang memenangkan deal                                      |
| `stage_changed_at`, `closed_at` | timestamp          | Untuk laporan siklus & periode                                       |
| `lock_version`                  | int UNSIGNED       | Optimistic locking ([ADR-0003](adr/0003-optimistic-locking-deal.md)) |

Indeks: `(owner_id, stage)` untuk papan & dashboard sales, `(stage, closed_at)` untuk laporan.

### `deal_stage_histories` (append-only)

| Kolom                    | Keterangan                                                      |
| ------------------------ | --------------------------------------------------------------- |
| `from_stage`, `to_stage` | `from_stage` NULL = deal baru dibuat                            |
| `amount`                 | Nilai deal saat itu (laporan historis tidak berubah)            |
| `user_id`, `note`        | Pelaku dan catatan (mis. "Otomatis: penawaran QUO-... dikirim") |

Model menolak `update` dan `delete` (event `updating`/`deleting` melempar `LogicException`).

### `quotations` & `quotation_items`

| Kolom                                                | Keterangan                                                                      |
| ---------------------------------------------------- | ------------------------------------------------------------------------------- |
| `number`                                             | `QUO-YYYYMM-NNNN`                                                               |
| `status`                                             | draft, pending_approval, approved, sent, accepted, rejected, expired, cancelled |
| `subtotal`, `discount_total`, `tax_amount`, `total`  | BIGINT, dihitung `QuotationCalculator`                                          |
| `tax_rate`                                           | DECIMAL(5,2), disalin dari config saat dibuat                                   |
| `max_discount_percent`                               | Diskon baris tertinggi, dasar aturan persetujuan                                |
| `approved_by`, `*_at`                                | Jejak waktu: diajukan, disetujui, dikirim, diputuskan                           |
| `review_note`                                        | Catatan manajer saat mengembalikan / alasan penolakan pelanggan                 |
| item: `unit_price`, `discount_percent`, `line_total` | Harga final per dokumen (tidak ikut harga produk)                               |

### Tabel lain

| Tabel           | Catatan                                                                           |
| --------------- | --------------------------------------------------------------------------------- |
| `customers`     | `code` UNIQUE (`CUS-0001`), `name` divalidasi unik agar tidak dobel               |
| `contacts`      | `is_primary` dijaga satu per pelanggan oleh `ContactController`                   |
| `products`      | `sku` UNIQUE huruf besar, `price` harga standar                                   |
| `activities`    | Indeks `(owner_id, done_at, due_at)` untuk tab agenda & pengingat                 |
| `sales_targets` | UNIQUE `(user_id, period)`, `period` = `"YYYY-MM"`                                |
| `notifications` | Tabel bawaan Laravel; `data` berisi `kind`, `title`, `message`, `route`, `params` |

## Data contoh

`php artisan migrate --seed` memutar ulang ±5 bulan kerja tim lewat service yang sama dengan aplikasi (deterministik dengan `mt_srand(42)`): 6 pengguna, 24 pelanggan, 15 produk, ±100 deal (menang, kalah, dan terbuka), ±100 penawaran berbagai status, ±350 aktivitas, target bulanan, dan notifikasi.
