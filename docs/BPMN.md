# Proses Bisnis (BPMN)

Dokumen ini membandingkan proses penjualan B2B **sebelum** (as-is) dan **sesudah** (to-be) aplikasi dipakai, dengan fokus pada penawaran harga dan persetujuan diskon.

## 1. Proses as-is (Excel + Word + WhatsApp)

```mermaid
flowchart LR
    subgraph Sales["Sales"]
        A([Ada calon pelanggan]) --> B[Catat di Excel pribadi]
        B --> C[Buat penawaran di Word<br/>diskon ditentukan sendiri]
        C --> D[Kirim lewat email/WA]
        D --> E{Ingat follow-up?}
        E -- Tidak --> X([Pelanggan pindah ke kompetitor])
        E -- Ya --> F[Negosiasi]
    end
    subgraph Manajer["Manajer"]
        G[Minta rekap tiap Jumat]
        H[Tahu diskon setelah deal jadi]
    end
    B -.-> G
    F --> H
```

| Masalah                                      | Dampak                                                   |
| -------------------------------------------- | -------------------------------------------------------- |
| Data prospek di Excel masing-masing          | Nilai pipeline tidak diketahui, rekap mingguan beda-beda |
| Diskon tanpa persetujuan                     | Margin tergerus, harga antar-pelanggan tidak konsisten   |
| Follow-up bergantung ingatan                 | Penawaran terkirim tidak ditanyakan lagi                 |
| Penawaran Word tanpa nomor & versi           | Pelanggan menerima versi berbeda, sulit ditelusuri       |
| Pencapaian target baru diketahui akhir bulan | Tidak sempat mengambil tindakan                          |

## 2. Proses to-be (dengan CRM Penjualan)

![BPMN to-be](bpmn/penawaran-harga-to-be.png)

File BPMN 2.0 yang bisa dibuka di [bpmn.io](https://demo.bpmn.io) atau Camunda Modeler: [`bpmn/penawaran-harga-to-be.bpmn`](bpmn/penawaran-harga-to-be.bpmn) (dirender dengan `bpmn-js`, 0 peringatan).

Versi Mermaid, termasuk pipeline dan follow-up:

```mermaid
flowchart LR
    subgraph Sales["Sales"]
        S1[Catat deal di pipeline] --> S2[Jadwalkan & selesaikan follow-up]
        S2 --> S3[Buat penawaran]
        S5[Revisi sesuai catatan]
        S6[Kirim ke pelanggan]
    end
    subgraph Manajer["Manajer Penjualan"]
        M1{Setujui diskon?}
    end
    subgraph Sistem["Sistem CRM"]
        X1[Hitung total & PPN]
        X2{Diskon > 10%?}
        X3[Deal maju ke Proposal]
        X4[[Pengingat follow-up terlambat<br/>& penawaran kedaluwarsa]]
        X5[Deal Menang = total penawaran]
    end
    subgraph Pelanggan["Pelanggan"]
        P1{Terima?}
    end
    S3 --> X1 --> X2
    X2 -- Ya --> M1
    X2 -- Tidak --> S6
    M1 -- Ya --> S6
    M1 -- Tidak --> S5 --> X1
    S6 --> X3 --> P1
    P1 -- Ya --> X5
    P1 -- Tidak --> S3
    X4 -.-> S2
```

## 3. Perbandingan

| Aspek             | As-is                    | To-be                                                |
| ----------------- | ------------------------ | ---------------------------------------------------- |
| Pipeline          | Excel per sales          | Papan kanban bersama, nilai tertimbang real time     |
| Diskon            | Bebas                    | Di atas batas wajib disetujui manajer lain           |
| Dokumen penawaran | Word tanpa nomor         | Nomor otomatis, status, versi revisi, cetak/PDF      |
| Follow-up         | Ingatan                  | Agenda per hari + pengingat otomatis                 |
| Nilai deal menang | Diketik manual           | Otomatis sama dengan penawaran yang diterima         |
| Laporan           | Rekap manual akhir bulan | Dashboard target, win rate, alasan kalah, ekspor CSV |
