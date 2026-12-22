# Diagram UML

Semua diagram ditulis dalam Mermaid sehingga tampil langsung di GitHub dan mudah diperbarui bersama kode.

## 1. Use case

```mermaid
flowchart LR
    S((Sales))
    M((Manajer<br/>Penjualan))
    J((Penjadwal))
    subgraph CRM["CRM Penjualan"]
        UC1([Kelola pelanggan & kontak])
        UC2([Catat deal])
        UC3([Pindah tahap di kanban])
        UC4([Tandai deal kalah])
        UC5([Buat & ajukan penawaran])
        UC6([Kirim / tandai diterima / ditolak])
        UC7([Buat revisi penawaran])
        UC8([Jadwalkan & selesaikan follow-up])
        UC9([Lihat dashboard])
        UC10([Setujui / kembalikan diskon])
        UC11([Pindahkan deal ke sales lain])
        UC12([Buka kembali deal kalah])
        UC13([Tetapkan target bulanan])
        UC14([Lihat laporan & unduh CSV])
        UC15([Kelola produk & pengguna])
        UC16([Tandai penawaran kedaluwarsa])
        UC17([Kirim pengingat follow-up])
    end
    S --- UC1 & UC2 & UC3 & UC4 & UC5 & UC6 & UC7 & UC8 & UC9
    M --- UC1 & UC2 & UC3 & UC9 & UC10 & UC11 & UC12 & UC13 & UC14 & UC15
    J --- UC16 & UC17
```

Manajer juga bisa melakukan semua yang dilakukan sales, tetapi **tidak bisa menyetujui penawaran buatannya sendiri**.

## 2. Class diagram (domain)

```mermaid
classDiagram
    class User {
        +Role role
        +bool is_active
        +isManager() bool
        +isSales() bool
    }
    class Customer {
        +string code
        +string name
        +nextCode()$ string
    }
    class Contact {
        +bool is_primary
    }
    class Deal {
        +string number
        +DealStage stage
        +int amount
        +int lock_version
        +weightedAmount() int
        +scopeOpen()
        +scopeVisibleTo(User)
    }
    class DealStageHistory {
        +DealStage from_stage
        +DealStage to_stage
        +int amount
    }
    class Quotation {
        +string number
        +QuotationStatus status
        +int total
        +float max_discount_percent
        +needsApproval() bool
    }
    class QuotationItem {
        +int quantity
        +int unit_price
        +float discount_percent
        +int line_total
    }
    class Product {
        +string sku
        +int price
    }
    class Activity {
        +ActivityType type
        +datetime due_at
        +datetime done_at
        +isOverdue() bool
    }
    class SalesTarget {
        +string period
        +int amount
    }
    class DealStage {
        <<enumeration>>
        prospecting
        qualification
        proposal
        negotiation
        won
        lost
        +probability() int
        +canMoveTo(DealStage) bool
    }
    class QuotationStatus {
        <<enumeration>>
        draft
        pending_approval
        approved
        sent
        accepted
        rejected
        expired
        cancelled
    }
    class DealService {
        +create(data, User) Deal
        +moveStage(Deal, DealStage, int version, User)
        +reopen(Deal, User)
        +reassign(Deal, User, User)
        +markWon(Deal, Quotation, User)
    }
    class QuotationService {
        +create(Deal, lines, data, User) Quotation
        +submit(Quotation, User)
        +approve(Quotation, User)
        +rejectDiscount(Quotation, User, note)
        +markSent(Quotation, User)
        +accept(Quotation, User)
        +expireOverdue() int
    }
    class QuotationCalculator {
        +lineTotal(qty, price, disc)$ int
        +totals(lines, taxRate)$ array
    }
    User "1" --> "*" Customer : pemilik
    User "1" --> "*" Deal : pemilik
    Customer "1" --> "*" Contact
    Customer "1" --> "*" Deal
    Deal "1" --> "*" DealStageHistory
    Deal "1" --> "*" Quotation
    Deal "1" --> "*" Activity
    Quotation "1" --> "*" QuotationItem
    QuotationItem "*" --> "1" Product
    User "1" --> "*" SalesTarget
    Deal ..> DealStage
    Quotation ..> QuotationStatus
    QuotationService ..> DealService
    QuotationService ..> QuotationCalculator
```

## 3. Sequence: penawaran dengan diskon besar sampai deal menang

```mermaid
sequenceDiagram
    actor S as Sales
    actor M as Manajer
    participant QC as QuotationController
    participant QS as QuotationService
    participant DS as DealService
    participant DB as MySQL
    S->>QC: POST /deals/{id}/quotations (diskon 15%, and_submit)
    QC->>QS: create() + submit() dalam satu transaksi
    QS->>DB: simpan baris, total = QuotationCalculator
    QS->>DB: status = pending_approval
    QS-->>M: notifikasi "Persetujuan diskon dibutuhkan"
    M->>QC: POST /quotations/{id}/approve
    QC->>QS: approve() (cek bukan pembuat)
    QS-->>S: notifikasi "Diskon disetujui"
    S->>QC: POST /quotations/{id}/send
    QC->>QS: markSent()
    QS->>DS: syncWithSentQuotation() → tahap Proposal, nilai = total
    S->>QC: POST /quotations/{id}/accept
    QC->>QS: accept()
    QS->>DB: SELECT deal FOR UPDATE
    QS->>DB: penawaran lain → cancelled
    QS->>DS: markWon() → tahap Menang, riwayat, notifikasi manajer
```

## 4. Sequence: konflik di papan kanban

```mermaid
sequenceDiagram
    actor A as Manajer
    actor B as Sales
    participant DS as DealService
    participant DB as MySQL
    A->>DS: moveStage(negotiation, version 5)
    DS->>DB: UPDATE … WHERE lock_version = 5
    DB-->>DS: 1 baris → version 6
    B->>DS: moveStage(proposal, version 5)
    DS->>DB: UPDATE … WHERE lock_version = 5
    DB-->>DS: 0 baris
    DS-->>B: StaleDealException
    Note over B: Halaman dimuat ulang + pesan<br/>"baru saja diubah pengguna lain"
```

## 5. State diagram: tahap deal

```mermaid
stateDiagram-v2
    [*] --> prospecting: deal dibuat
    prospecting --> qualification
    qualification --> proposal
    proposal --> negotiation
    negotiation --> proposal: boleh mundur
    qualification --> proposal: otomatis saat penawaran dikirim
    prospecting --> lost: alasan wajib
    qualification --> lost
    proposal --> lost
    negotiation --> lost
    proposal --> won: penawaran diterima
    negotiation --> won: penawaran diterima
    lost --> qualification: dibuka kembali (manajer)
    won --> [*]
```

Diagram status penawaran ada di [ARCHITECTURE.md §3.2](ARCHITECTURE.md#32-siklus-penawaran).

## 6. Activity diagram: menyelesaikan follow-up

```mermaid
flowchart TD
    A([Buka agenda hari ini]) --> B[Hubungi pelanggan]
    B --> C[Klik Selesai, isi hasil]
    C --> D{Perlu langkah lanjutan?}
    D -- Ya --> E[Isi judul & jadwal follow-up berikutnya]
    E --> F[Simpan: aktivitas lama selesai,<br/>aktivitas baru dibuat dalam satu transaksi]
    D -- Tidak --> G[Simpan: aktivitas selesai]
    F --> H{Perlu pindah tahap deal?}
    G --> H
    H -- Ya --> I[Pindah tahap di kanban / detail deal]
    H -- Tidak --> Z([Selesai])
    I --> Z
```

## 7. Deployment

```mermaid
flowchart LR
    U[Browser] -->|HTTPS| RP[Reverse proxy TLS]
    RP --> N[Nginx]
    subgraph Kontainer app
        N --> F[PHP-FPM 8.3<br/>Laravel]
        SV[Supervisor] --> F
        SV --> SC[schedule:work]
    end
    F --> DB[(MySQL 8)]
    SC --> DB
    GH[GitHub Actions] -->|CI: Pest, Vitest, Playwright| GH
    GH -->|build:demo| GP[GitHub Pages<br/>demo statis]
```
