import { addDays, Crm, DomainError, StaleError, todayWib } from '@/demo/domain';
import type { DemoDb } from '@/demo/types';
import { beforeEach, describe, expect, it } from 'vitest';

/**
 * Mode demo menjalankan aturan bisnis di browser (resources/js/demo/domain.ts).
 * Tes ini memastikan aturannya sama dengan tes Pest di tests/Feature (DealPipelineTest, QuotationFlowTest).
 */
function makeDb(): DemoDb {
    const now = Date.now();
    return {
        config: {
            discount_approval_threshold: 10,
            max_discount_percent: 50,
            tax_rate: 11,
            quotation_valid_days: 14,
            max_quotation_lines: 30,
            sources: ['Website'],
            industries: ['Ritel'],
            lost_reasons: ['Harga terlalu tinggi', 'Memilih kompetitor'],
            units: ['unit'],
        },
        users: [
            { id: 1, name: 'Rina', email: 'manager@crm.test', password: 'x', role: 'manager', department: null, phone: null, is_active: true },
            { id: 2, name: 'Hendra', email: 'hendra@crm.test', password: 'x', role: 'manager', department: null, phone: null, is_active: true },
            { id: 3, name: 'Fajar', email: 'sales@crm.test', password: 'x', role: 'sales', department: null, phone: null, is_active: true },
        ],
        customers: [
            {
                id: 10,
                code: 'CUS-0001',
                name: 'PT Contoh',
                industry: null,
                city: null,
                address: null,
                phone: null,
                email: null,
                website: null,
                owner_id: 3,
                is_active: true,
                created_at: now,
            },
        ],
        contacts: [],
        products: [{ id: 20, sku: 'ERP-LIC', name: 'Lisensi ERP', unit: 'lisensi', price: 3_600_000, description: null, is_active: true }],
        deals: [],
        histories: [],
        activities: [],
        quotations: [],
        quotation_items: [],
        targets: [],
        notifications: [],
        seq: 100,
        sessionUserId: 3,
    };
}

let crm: Crm;
let db: DemoDb;
const sales = () => db.users[2];
const line = (discount: number) => [{ product_id: 20, description: null, quantity: 10, unit_price: 3_600_000, discount_percent: discount }];
const newDeal = () =>
    crm.createDeal(
        { title: 'ERP', customer_id: 10, contact_id: null, owner_id: 3, stage: 'qualification', amount: 50_000_000, expected_close_date: null, source: null },
        sales(),
    );

beforeEach(() => {
    db = makeDb();
    crm = new Crm(db);
});

describe('deal (DealService)', () => {
    it('mencatat riwayat dan menaikkan lock_version setiap pindah tahap', () => {
        const deal = newDeal();
        crm.moveStage(deal, 'negotiation', 0, sales());
        expect(deal.stage).toBe('negotiation');
        expect(deal.lock_version).toBe(1);
        expect(db.histories.map((h) => h.to_stage)).toEqual(['qualification', 'negotiation']);
    });

    it('menolak versi basi, langsung menang, dan kalah tanpa alasan', () => {
        const deal = newDeal();
        crm.moveStage(deal, 'proposal', 0, sales());
        expect(() => crm.moveStage(deal, 'negotiation', 0, sales())).toThrow(StaleError);
        expect(() => crm.moveStage(deal, 'won', 1, sales())).toThrow(DomainError);
        expect(() => crm.moveStage(deal, 'lost', 1, sales())).toThrow('Pilih alasan deal kalah.');
    });

    it('transaksi membatalkan semua perubahan bila ada aturan yang dilanggar', () => {
        const deal = newDeal();
        expect(() =>
            crm.transaction(() => {
                crm.moveStage(deal, 'proposal', 0, sales());
                crm.moveStage(deal, 'won', 1, sales());
            }),
        ).toThrow(DomainError);
        expect(db.deals[0].stage).toBe('qualification');
        expect(db.histories).toHaveLength(1);
    });
});

describe('penawaran (QuotationService)', () => {
    it('diskon di atas batas menunggu manajer; manajer lain diberi tahu', () => {
        const q = crm.createQuotation(newDeal(), line(15), {}, sales());
        expect(q.total).toBe(33_966_000); // 36 jt × 85% = 30,6 jt + PPN 11%
        crm.submit(q, sales());
        expect(q.status).toBe('pending_approval');
        expect(db.notifications.map((n) => n.user_id).sort()).toEqual([1, 2]);
    });

    it('manajer tidak boleh menyetujui penawaran buatannya sendiri', () => {
        const deal = crm.createDeal(
            { title: 'X', customer_id: 10, contact_id: null, owner_id: 1, stage: 'qualification', amount: 1, expected_close_date: null, source: null },
            db.users[0],
        );
        const q = crm.createQuotation(deal, line(20), {}, db.users[0]);
        crm.submit(q, db.users[0]);
        expect(() => crm.approve(q, db.users[0])).toThrow('buatan sendiri');
        crm.approve(q, db.users[1]);
        expect(q.status).toBe('approved');
    });

    it('dikirim -> deal ke Proposal; diterima -> deal menang dan penawaran lain batal', () => {
        const deal = newDeal();
        const other = crm.createQuotation(deal, line(0), {}, sales());
        const q = crm.createQuotation(deal, line(5), {}, sales());
        crm.submit(q, sales());
        crm.markSent(q, sales());
        expect(deal.stage).toBe('proposal');
        expect(deal.amount).toBe(q.total);

        crm.accept(q, sales());
        expect(deal.stage).toBe('won');
        expect(deal.won_quotation_id).toBe(q.id);
        expect(other.status).toBe('cancelled');
    });

    it('penawaran yang lewat masa berlaku kedaluwarsa dan tidak bisa diterima', () => {
        const q = crm.createQuotation(newDeal(), line(0), {}, sales());
        crm.submit(q, sales());
        crm.markSent(q, sales());
        q.valid_until = addDays(todayWib(), -1);
        expect(() => crm.accept(q, sales())).toThrow('masa berlaku');
        crm.expireOverdue();
        expect(q.status).toBe('expired');
    });
});

describe('metrik (SalesMetrics)', () => {
    it('menghitung pipeline tertimbang per tahap', () => {
        newDeal(); // kualifikasi 25%
        const p = crm.pipeline();
        expect(p.find((s) => s.stage === 'qualification')).toMatchObject({ count: 1, amount: 50_000_000, weighted: 12_500_000 });
    });
});
