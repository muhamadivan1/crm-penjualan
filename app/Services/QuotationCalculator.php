<?php

namespace App\Services;

/**
 * Perhitungan total penawaran. Murni (tanpa database) sehingga mudah dites,
 * dan rumusnya disalin 1:1 ke resources/js/lib/quotation.ts untuk pratinjau di form
 * serta ke mode demo, agar angka di layar = angka yang disimpan server.
 *
 * Semua nilai dalam rupiah utuh (integer). Pembulatan hanya dilakukan per baris
 * dan sekali untuk PPN, setengah dibulatkan ke atas.
 */
final class QuotationCalculator
{
    /** Total satu baris setelah diskon: qty × harga × (100 − diskon%) / 100. */
    public static function lineTotal(int $quantity, int $unitPrice, float $discountPercent): int
    {
        return (int) round($quantity * $unitPrice * (100 - $discountPercent) / 100);
    }

    /**
     * @param  list<array{quantity:int, unit_price:int, discount_percent:float|int}>  $lines
     * @return array{subtotal:int, discount_total:int, tax_amount:int, total:int, max_discount_percent:float, lines:list<int>}
     */
    public static function totals(array $lines, float $taxRate): array
    {
        $subtotal = 0;
        $net = 0;
        $max = 0.0;
        $lineTotals = [];

        foreach ($lines as $line) {
            $gross = $line['quantity'] * $line['unit_price'];
            $lineTotal = self::lineTotal($line['quantity'], $line['unit_price'], (float) $line['discount_percent']);
            $subtotal += $gross;
            $net += $lineTotal;
            $max = max($max, (float) $line['discount_percent']);
            $lineTotals[] = $lineTotal;
        }

        $tax = (int) round($net * $taxRate / 100);

        return [
            'subtotal' => $subtotal,
            'discount_total' => $subtotal - $net,
            'tax_amount' => $tax,
            'total' => $net + $tax,
            'max_discount_percent' => $max,
            'lines' => $lineTotals,
        ];
    }
}
