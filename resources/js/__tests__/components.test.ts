import ProgressBar from '@/components/ProgressBar.vue';
import QuotationLinesEditor from '@/components/QuotationLinesEditor.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import type { ProductOption, QuotationLine } from '@/types';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

const products: ProductOption[] = [
    { id: 1, sku: 'ERP-LIC', name: 'Lisensi ERP', unit: 'lisensi', price: 3_600_000 },
    { id: 2, sku: 'ERP-IMPL', name: 'Implementasi ERP', unit: 'paket', price: 45_000_000 },
];
const rules = { tax_rate: 11, approval_threshold: 10, max_discount: 50, max_lines: 30 };

describe('StatusBadge', () => {
    it('menampilkan label dan menyimpan status untuk pengujian/penataan', () => {
        const w = mount(StatusBadge, { props: { status: 'pending_approval', label: 'Menunggu Persetujuan' } });
        expect(w.text()).toBe('Menunggu Persetujuan');
        expect(w.attributes('data-status')).toBe('pending_approval');
        expect(w.classes()).toContain('bg-amber-50');
    });
});

describe('ProgressBar', () => {
    it('membatasi lebar 100% dan memberi warna sesuai pencapaian', () => {
        const over = mount(ProgressBar, { props: { value: 135 } });
        expect(over.find('[style]').attributes('style')).toContain('width: 100%');
        expect(over.find('[style]').classes()).toContain('bg-emerald-600');
        expect(
            mount(ProgressBar, { props: { value: 20 } })
                .find('[style]')
                .classes(),
        ).toContain('bg-rose-500');
        expect(mount(ProgressBar, { props: { value: null } }).attributes('aria-valuenow')).toBe('0');
    });
});

describe('QuotationLinesEditor', () => {
    const mountEditor = (lines: QuotationLine[]) =>
        mount(QuotationLinesEditor, { props: { modelValue: lines, products, rules, errors: {}, 'onUpdate:modelValue': () => {} } });

    it('menghitung pratinjau total sama seperti server', () => {
        const w = mountEditor([
            { product_id: 1, description: null, quantity: 10, unit_price: 3_600_000, discount_percent: 10 },
            { product_id: 2, description: null, quantity: 1, unit_price: 45_000_000, discount_percent: 0 },
        ]);
        expect(w.get('[data-testid="grand-total"]').text()).toBe('Rp 85.914.000');
        expect(w.text()).not.toContain('menunggu persetujuan manajer');
    });

    it('mengisi harga standar saat produk dipilih dan memperingatkan diskon besar', async () => {
        const lines = reactive<QuotationLine[]>([{ product_id: null, description: null, quantity: 2, unit_price: null, discount_percent: 15 }]);
        const w = mountEditor(lines);
        await w.get('select').setValue('2');
        expect(lines[0].unit_price).toBe(45_000_000);
        expect(w.text()).toContain('menunggu persetujuan manajer');
    });

    it('menambah dan menghapus baris', async () => {
        const lines = reactive<QuotationLine[]>([{ product_id: 1, description: null, quantity: 1, unit_price: 3_600_000, discount_percent: 0 }]);
        const w = mountEditor(lines);
        await w
            .findAll('button')
            .find((b) => b.text().includes('Tambah produk'))!
            .trigger('click');
        expect(lines).toHaveLength(2);
        await w.get('[aria-label="Hapus baris 2"]').trigger('click');
        expect(lines).toHaveLength(1);
    });
});
