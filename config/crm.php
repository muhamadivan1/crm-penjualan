<?php

/*
| Pengaturan khusus aplikasi CRM Penjualan.
| Nilai yang sering berubah antarperusahaan bisa diatur lewat .env tanpa menyentuh kode.
*/

return [
    // Diskon per baris di atas persentase ini membuat penawaran wajib disetujui manajer
    'discount_approval_threshold' => (float) env('CRM_DISCOUNT_APPROVAL_THRESHOLD', 10),

    // Diskon maksimum yang boleh diketik sama sekali (pengaman salah ketik, mis. 90%)
    'max_discount_percent' => 50,

    // Tarif PPN dalam persen. Dibuat konfigurasi karena tarif & dasar pengenaan bisa berubah sesuai regulasi
    'tax_rate' => (float) env('CRM_TAX_RATE', 11),

    // Masa berlaku default penawaran (hari sejak dibuat)
    'quotation_valid_days' => 14,

    // Batas jumlah baris produk dalam satu penawaran
    'max_quotation_lines' => 30,

    'sources' => ['Website', 'Referensi pelanggan', 'Pameran', 'Telepon masuk', 'Media sosial', 'Kunjungan langsung'],

    'industries' => ['Manufaktur', 'Ritel', 'Distribusi', 'Pendidikan', 'Kesehatan', 'Perhotelan', 'Pemerintahan', 'Jasa Keuangan', 'Teknologi', 'Lainnya'],

    'lost_reasons' => ['Harga terlalu tinggi', 'Memilih kompetitor', 'Anggaran ditunda', 'Tidak ada respons', 'Kebutuhan berubah', 'Lainnya'],

    'units' => ['unit', 'lisensi', 'paket', 'hari', 'bulan', 'tahun', 'set', 'jam'],
];
