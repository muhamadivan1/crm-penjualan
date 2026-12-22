import { formatDate, formatMonth, formatNumber, formatPercent, formatRupiah, formatRupiahShort, initials } from '@/lib/format';
import { describe, expect, it } from 'vitest';

describe('format', () => {
    it('memformat rupiah tanpa desimal', () => {
        expect(formatRupiah(1250000)).toBe('Rp 1.250.000');
        expect(formatRupiah(null)).toBe('-');
    });

    it('meringkas rupiah besar untuk kartu statistik', () => {
        expect(formatRupiahShort(39_908_357)).toBe('Rp 39,9 jt');
        expect(formatRupiahShort(1_250_000_000)).toBe('Rp 1,25 M');
        expect(formatRupiahShort(750_000)).toBe('Rp 750.000');
    });

    it('memformat persen tanpa nol berlebih', () => {
        expect(formatPercent(12.5)).toBe('12,5%');
        expect(formatPercent(10)).toBe('10%');
        expect(formatPercent(null)).toBe('-');
    });

    it('memformat periode bulan dan tanggal tanpa bergeser hari', () => {
        expect(formatMonth('2026-12')).toBe('Des 2026');
        expect(formatMonth('2027-01', true)).toBe('Januari 2027');
        expect(formatDate('2026-12-01')).toBe('1 Des 2026');
    });

    it('memformat angka dan inisial', () => {
        expect(formatNumber(10832)).toBe('10.832');
        expect(initials('Rina Kusumawati')).toBe('RK');
    });
});
