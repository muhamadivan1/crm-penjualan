import { lineTotal, quotationTotals } from '@/lib/quotation';
import { describe, expect, it } from 'vitest';

/*
| Angka di tes ini SAMA dengan tests/Unit/QuotationCalculatorTest.php.
| Jika rumus di PHP berubah, tes ini harus ikut berubah (dan sebaliknya),
| sehingga pratinjau total di browser tidak pernah berbeda dari yang disimpan server.
*/
describe('kalkulator penawaran', () => {
    it('menghitung total baris setelah diskon dengan pembulatan rupiah', () => {
        expect(lineTotal(3, 1_000_000, 0)).toBe(3_000_000);
        expect(lineTotal(3, 1_000_000, 12.5)).toBe(2_625_000);
        expect(lineTotal(7, 333_333, 2.5)).toBe(2_274_998);
    });

    it('menghitung subtotal, diskon, PPN, dan total', () => {
        const t = quotationTotals(
            [
                { quantity: 10, unit_price: 3_600_000, discount_percent: 10 },
                { quantity: 1, unit_price: 45_000_000, discount_percent: 0 },
            ],
            11,
        );
        expect(t).toEqual({
            subtotal: 81_000_000,
            discount_total: 3_600_000,
            tax_amount: 8_514_000,
            total: 85_914_000,
            max_discount_percent: 10,
            lines: [32_400_000, 45_000_000],
        });
    });

    it('membulatkan PPN setengah ke atas', () => {
        expect(quotationTotals([{ quantity: 1, unit_price: 1_005, discount_percent: 0 }], 11).tax_amount).toBe(111);
    });
});
