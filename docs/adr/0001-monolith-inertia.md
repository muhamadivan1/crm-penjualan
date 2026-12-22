# ADR-0001: Monolith Laravel + Inertia.js (bukan SPA + REST API terpisah)

- Status: Diterima
- Tanggal: 2026-12-22

## Konteks

Aplikasi dipakai tim sales internal (puluhan pengguna), dikembangkan satu orang, dan butuh interaksi yang terasa seperti SPA (papan kanban, form penawaran dengan pratinjau total). Tidak ada klien lain (aplikasi mobile, integrasi pihak ketiga) yang butuh API publik di versi ini.

## Keputusan

Memakai **Laravel 13 sebagai monolith** dengan **Inertia.js v3 + Vue 3**. Controller mengirim props langsung ke halaman Vue; routing, autentikasi sesi, validasi, dan otorisasi tetap di Laravel.

## Konsekuensi

- (+) Satu codebase, satu deployment, tanpa token/CORS. Validasi & Policy hanya ditulis sekali di server.
- (+) Navigasi tanpa reload penuh, komponen Vue bisa dites dengan Vitest.
- (−) Bila nanti butuh aplikasi mobile, perlu menambah API (bisa memakai service yang sama, karena logika bisnis tidak ada di controller).
