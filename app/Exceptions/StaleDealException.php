<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dilempar saat deal sudah diubah orang lain sejak halaman dibuka (optimistic locking gagal).
 * Ditangani di bootstrap/app.php: kembali ke halaman sebelumnya dengan pesan error.
 */
class StaleDealException extends RuntimeException
{
    public function __construct(string $dealNumber)
    {
        parent::__construct("Deal {$dealNumber} baru saja diubah pengguna lain. Halaman sudah dimuat ulang, silakan cek lalu ulangi.");
    }
}
