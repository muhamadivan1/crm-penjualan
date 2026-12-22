# Panduan Menjelaskan Proyek saat Wawancara

## Pitch 30 detik

> "Saya membangun CRM penjualan B2B dengan Laravel 13, Vue 3 lewat Inertia, dan MySQL. Sales mengelola deal di papan kanban, membuat penawaran harga, dan menjadwalkan follow-up. Aturan bisnisnya dijaga di server: diskon di atas 10% wajib disetujui manajer lain, deal hanya bisa menang lewat penawaran yang diterima sehingga nilainya selalu sama dengan dokumen, dan ada optimistic locking supaya dua orang yang menggeser kartu yang sama tidak saling menimpa. Ada 74 tes Pest di MySQL, ditambah Vitest dan Playwright di CI."

## Poin teknis yang bisa ditonjolkan

| Topik                     | Yang bisa diceritakan                                                                                                                                                                                           |
| ------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Optimistic locking        | Kolom `lock_version` + `UPDATE ... WHERE lock_version = ?`. Kenapa bukan `FOR UPDATE`: pengguna mengambil keputusan dari halaman yang dibuka menit sebelumnya ([ADR-0003](adr/0003-optimistic-locking-deal.md)) |
| Uang sebagai integer      | BIGINT rupiah, pembulatan per baris & sekali untuk PPN, rumus yang sama di PHP dan TypeScript dengan tes angka yang sama ([ADR-0002](adr/0002-uang-sebagai-integer.md))                                         |
| Pemisahan tugas           | Pembuat penawaran tidak bisa menyetujui diskonnya sendiri, dicek di Policy **dan** service                                                                                                                      |
| Service layer             | Controller tipis. Semua perubahan tahap lewat `DealService` agar riwayat, locking, dan notifikasi tidak bisa terlewat                                                                                           |
| Append-only history       | `deal_stage_histories` menolak update/delete di level model, dipakai untuk audit dan laporan                                                                                                                    |
| Concurrency saat menerima | `lockForUpdate()` pada deal agar dua penawaran tidak sama-sama diterima                                                                                                                                         |
| Agregasi SQL              | Dashboard memakai `SUM/COUNT/GROUP BY`, `withCount`/`withSum`, strict mode mencegah N+1                                                                                                                         |
| Seeder realistis          | Memutar ulang ±5 bulan kerja tim lewat service yang sama, deterministik (`mt_srand`)                                                                                                                            |
| Mode demo                 | Halaman Vue yang sama, "server" TypeScript di browser, sehingga perekrut bisa mencoba tanpa instalasi ([ADR-0004](adr/0004-mode-demo-tanpa-server.md))                                                          |
| Aksesibilitas             | Drag & drop punya alternatif pilihan "Pindah ke" untuk keyboard dan layar sentuh                                                                                                                                |

## Pertanyaan yang mungkin muncul

**Kenapa deal tidak bisa langsung digeser ke "Menang"?**
Supaya nilai penjualan yang dilaporkan selalu bisa dibuktikan dengan dokumen. Kalau bebas digeser, sales bisa menandai menang dengan angka estimasi, dan laporan target menjadi tidak bisa dipercaya.

**Bagaimana kalau dua manajer menyetujui penawaran yang sama bersamaan?**
Service memeriksa status harus `pending_approval`. Yang kedua akan gagal dengan pesan "tidak sedang menunggu persetujuan". Untuk penerimaan penawaran yang lebih kritis, baris deal dikunci di dalam transaksi.

**Kenapa angka di form bisa sama persis dengan yang disimpan?**
Rumusnya fungsi murni yang ditulis sekali di PHP lalu disalin ke TypeScript, dan kedua sisi dites dengan kasus yang sama, termasuk kasus pembulatan. Server tetap menghitung ulang; angka dari browser diabaikan.

**Apa yang akan ditambahkan berikutnya?**
Persetujuan bertingkat berdasarkan nominal, kirim penawaran langsung lewat email dengan PDF terlampir, impor pelanggan dari Excel, dan integrasi ke modul faktur (ERP) saat deal menang.

**Apa kekurangannya?**
Aturan bisnis ada di dua bahasa untuk keperluan demo (sumber kebenaran tetap Laravel), Docker belum dicoba di lingkungan pembuat, dan belum ada 2FA maupun log audit untuk perubahan data master. Semua tercatat di [SECURITY.md](SECURITY.md).

## Alur demo yang disarankan (±3 menit)

1. Masuk sebagai **Sales**, buka **Pipeline**, pindahkan satu kartu.
2. Buka deal, **Buat penawaran** dengan diskon 15%: tunjukkan peringatan kuning dan pratinjau total.
3. Ganti ke **Manajer** lewat panel demo, setujui dari dashboard.
4. Kembali ke **Sales**, tandai terkirim lalu diterima: deal Menang, nilai sama dengan penawaran.
5. Tutup dengan **Laporan**: win rate dan alasan kalah.
