<?php

namespace App\Enums;

/**
 * Peran pengguna. Hak akses kasar dijaga middleware `role` di routes/web.php,
 * aturan per data (mis. sales hanya melihat deal miliknya) dijaga Policy.
 */
enum Role: string
{
    case Manager = 'manager'; // Manajer penjualan: melihat semua, menyetujui diskon, target, laporan, pengguna
    case Sales = 'sales';     // Sales: mengelola pelanggan, deal, aktivitas, dan penawaran miliknya

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Manajer Penjualan',
            self::Sales => 'Sales',
        };
    }
}
