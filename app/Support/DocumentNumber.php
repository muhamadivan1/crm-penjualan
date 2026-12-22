<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Pembuat nomor dokumen berurutan per bulan, contoh: PO-202612-0007.
 *
 * Harus dipanggil di dalam DB::transaction(). Baris dokumen terakhir bulan itu
 * dikunci (SELECT ... FOR UPDATE) agar dua pengguna yang menyimpan bersamaan
 * tidak mendapat nomor yang sama. Kolom `number` juga UNIQUE sebagai pengaman terakhir.
 */
class DocumentNumber
{
    /**
     * @param  class-string<Model>  $model
     */
    public static function next(string $model, string $prefix): string
    {
        $period = now()->format('Ym');
        $base = "{$prefix}-{$period}-";

        $last = $model::query()
            ->where('number', 'like', $base.'%')
            ->orderByDesc('number')
            ->lockForUpdate()
            ->value('number');

        $sequence = $last ? ((int) substr($last, strlen($base))) + 1 : 1;

        return $base.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
