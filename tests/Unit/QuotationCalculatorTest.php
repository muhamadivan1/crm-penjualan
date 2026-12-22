<?php

use App\Services\QuotationCalculator;

it('menghitung total baris setelah diskon dengan pembulatan rupiah', function () {
    expect(QuotationCalculator::lineTotal(3, 1_000_000, 0))->toBe(3_000_000)
        ->and(QuotationCalculator::lineTotal(3, 1_000_000, 12.5))->toBe(2_625_000)
        // 7 × 333.333 × 97,5% = 2.274.997,725 -> 2.274.998
        ->and(QuotationCalculator::lineTotal(7, 333_333, 2.5))->toBe(2_274_998);
});

it('menghitung subtotal, diskon, PPN, dan total penawaran', function () {
    $totals = QuotationCalculator::totals([
        ['quantity' => 10, 'unit_price' => 3_600_000, 'discount_percent' => 10],  // 36.000.000 -> 32.400.000
        ['quantity' => 1, 'unit_price' => 45_000_000, 'discount_percent' => 0],  // 45.000.000
    ], 11);

    expect($totals)->toMatchArray([
        'subtotal' => 81_000_000,
        'discount_total' => 3_600_000,
        'tax_amount' => 8_514_000,           // 11% × 77.400.000
        'total' => 85_914_000,
        'max_discount_percent' => 10.0,
        'lines' => [32_400_000, 45_000_000],
    ]);
});

it('membulatkan PPN setengah ke atas', function () {
    // 11% × 1.005 = 110,55 -> 111
    expect(QuotationCalculator::totals([['quantity' => 1, 'unit_price' => 1_005, 'discount_percent' => 0]], 11)['tax_amount'])->toBe(111);
});
